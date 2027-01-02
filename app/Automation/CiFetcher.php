<?php

namespace App\Automation;

use App\AiChat\GitHub;
use App\Integrations\BaseUrl;
use App\Integrations\GitLab;
use App\Integrations\ServiceError;
use App\Models\AutomationFetch;
use App\Models\AutomationRun;
use App\Models\AutomationSource;
use App\Models\Project;
use App\Models\User;
use App\Support\FailureLog;
use App\Support\GitHubRepo;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Tự lấy kết quả automation từ GitHub Actions hoặc GitLab CI (docs/PLAN.md mục 4.4). Hệ thống chỉ gọi ra ngoài: cron hỏi có
 * lượt chạy nào vừa xong, tải artifact, ghi qua AutomationService như khi CI gửi tới. Nhờ vậy dùng được cả khi máy chủ không có địa chỉ
 * Internet, và lúc máy chủ tắt thì bật lên lấy bù. Mỗi lượt chạy (kể cả chạy lại) chỉ xét một lần, ghi ở automation_fetches.
 *
 * @phpstan-type Outcome array{status: string, reason?: string, message?: string|null, automation_run_id?: int|null, kept?: int, dropped?: int}
 */
class CiFetcher
{
    /** Trang danh sách lượt chạy đọc mỗi lần hỏi, 100 lượt một trang */
    private const PAGES = 3;

    /** GitHub giữ artifact tối đa 90 ngày: lượt cũ hơn không còn gì để lấy */
    private const MAX_DAYS = 90;

    private const MAX_ARTIFACTS = 60;

    /** Số lần thử một lượt chạy không tải được, rồi bỏ qua để các lượt sau không phải chờ */
    private const TRIES = 3;

    /** Lượt bị huỷ giữa chừng, bị bỏ qua thì không có kết quả đáng tin */
    private const FINISHED = ['success', 'failure', 'timed_out'];

    public function __construct(private AutomationService $service, private ReportStore $reports) {}

    /**
     * Nối dự án với repo automation. Token để trống thì giữ token cũ. Kiểm thật với GitHub trước khi lưu.
     *
     * @param  array{provider: string, base_url: string|null, repo: string, branch: string|null, workflow: string|null, artifact: string|null, with_report: bool, token: string|null}  $data
     */
    public function configure(Project $project, User $user, array $data): AutomationSource
    {
        $current = AutomationSource::query()->where('project_id', $project->id)->first();
        $provider = $data['provider'];
        $base = $provider === 'gitlab' && ($data['base_url'] ?? '') !== '' ? BaseUrl::clean((string) $data['base_url']) : null;

        if ($provider === 'gitlab' && ($data['base_url'] ?? '') !== '' && $base === null) {
            throw ValidationException::withMessages(['base_url' => __('integrations.error.base_url')]);
        }

        $name = $provider === 'gitlab' ? GitLab::path($data['repo'], $base) : GitHubRepo::name($data['repo']);

        if ($name === null) {
            throw ValidationException::withMessages(['repo' => self::text($provider, 'error.repo_format')]);
        }

        // token cũ chỉ dùng lại cho đúng máy chủ đã cấp nó
        $same = $current !== null && $current->provider === $provider && $current->base_url === $base;
        $token = $data['token'] ?? null;
        $token = $token !== null && $token !== '' ? $token : ($same ? self::token($current) : null);

        if ($token === null) {
            throw ValidationException::withMessages(['token' => self::text($provider, 'error.token_required')]);
        }

        $ci = self::client($provider, $token, $base);

        try {
            $login = (string) ($ci->user()['login'] ?? '');
            $repo = (string) ($ci->repo($name)['full_name'] ?? $name);
            $workflow = $this->workflow($ci, $repo, $provider === 'github' ? $data['workflow'] : null);
            $runs = $ci->runs($repo, $workflow, $data['branch'], null, 5);
            $this->checkDownload($ci, $repo, $runs);
        } catch (ServiceError $e) {
            $field = match (true) {
                $e->reason === 'not_found' => 'repo', $base !== null && in_array($e->reason, ['connection', 'not_api'], true) => 'base_url', default => 'token'
            };
            throw ValidationException::withMessages([$field => self::text($provider, 'error.'.self::reason($e))]);
        }

        $source = $current ?? new AutomationSource(['project_id' => $project->id]);
        $source->fill([
            'provider' => $provider, 'base_url' => $base, 'repo' => $repo, 'branch' => $data['branch'], 'workflow' => $workflow, 'artifact' => $data['artifact'], 'with_report' => $data['with_report'],
            'token' => $token, 'token_hint' => '…'.Str::substr($token, -4), 'github_login' => $login !== '' ? $login : null, 'updated_by' => $user->id, 'error' => null,
        ]);

        if ($source->isDirty(['provider', 'base_url', 'repo'])) {
            // bắt đầu từ lượt chạy mới nhất: nối xong là thấy kết quả, không kéo về cả lịch sử
            $source->since = isset($runs[0]['created_at']) ? self::at($runs[0]['created_at']) : now();
            $current?->fetches()->delete();
        } elseif ($source->isDirty(['branch', 'workflow', 'artifact'])) {
            // lượt bỏ qua vì cấu hình cũ thì xét lại theo cấu hình mới
            $source->fetches()->whereIn('status', ['skipped', 'failed'])->delete();
        }

        $source->save();
        $this->log($project, $user, $current === null ? 'github_connected' : 'github_updated', $source);

        return $source->setRelation('project', $project)->setRelation('editor', $user);
    }

    public function toggle(AutomationSource $source, User $user, bool $on): void
    {
        AutomationSource::withoutTimestamps(fn () => $source->update(['is_active' => $on]));
        $this->log($source->project, $user, $on ? 'github_resumed' : 'github_paused', $source);
    }

    public function disconnect(AutomationSource $source, User $user): void
    {
        $source->delete();
        $this->log($source->project, $user, 'github_disconnected', $source);
    }

    /**
     * Hỏi nơi chạy CI một lần và lấy các lượt chạy chưa xét, cũ trước.
     *
     * @param  bool  $retry  người dùng bấm Lấy ngay: thử lại cả lượt đã lỗi
     * @return array{imported: int, skipped: int, failed: int, error: string|null, busy: bool}
     */
    public function check(AutomationSource $source, int $limit, bool $retry = false): array
    {
        $done = ['imported' => 0, 'skipped' => 0, 'failed' => 0, 'error' => null, 'busy' => false];
        $lock = Cache::lock("automation-fetch:{$source->id}", 900);

        if (! $lock->get()) {
            return [...$done, 'busy' => true];
        }

        try {
            $retry && $source->fetches()->where('status', 'failed')->delete();
            $owner = $this->owner($source);
            $token = self::token($source);

            if ($token === null || $owner === null) {
                return [...$done, 'error' => $this->failed($source, $token === null ? 'token_unreadable' : 'owner')];
            }

            $ci = self::client($source->provider, $token, $source->base_url);

            foreach (array_slice($this->pending($ci, $source), 0, $limit) as $run) {
                $outcome = $this->take($ci, $source, $owner, $run);
                $this->record($source, $run, $outcome);
                $done[match ($outcome['status']) {
                    'imported' => 'imported', 'failed' => 'failed', default => 'skipped'
                }]++;
            }

            $this->mark($source, null);

            return $done;
        } catch (ServiceError $e) {
            return [...$done, 'error' => $this->failed($source, self::reason($e))];
        } finally {
            $lock->release();
        }
    }

    /** @return list<array<string, mixed>> lượt chạy chưa xét, cũ trước */
    private function pending(CiClient $ci, AutomationSource $source): array
    {
        $since = $source->since->max(now()->subDays(self::MAX_DAYS))->utc()->format('Y-m-d\TH:i:s\Z');
        $runs = [];

        for ($page = 1; $page <= self::PAGES; $page++) {
            $batch = $ci->runs($source->repo, $source->workflow, $source->branch, $since, 100, $page);
            array_push($runs, ...$batch);

            if (count($batch) < 100) {
                break;
            }
        }

        $fetches = $source->fetches()->whereIn('run_id', array_column($runs, 'id'))->orderBy('attempt')->get();
        $seen = $fetches->map(fn (AutomationFetch $f): string => "{$f->run_id}-{$f->attempt}")->all();

        if ($source->provider === 'gitlab') {
            // chạy lại job trong GitLab không tạo số lần chạy: pipeline cũ đổi giờ cập nhật là có lần chạy mới, và chỉ lấy
            // artifact của job xong sau lần trước (chạy tiếp một job deploy thì không có gì mới để lấy). GitLab trả giờ có phần
            // nghìn giây còn database chỉ giữ tới giây: so theo giây, không thì lần hỏi nào cũng thấy mới hơn
            $last = $fetches->keyBy('run_id');
            $runs = array_map(function (array $r) use ($last): array {
                $before = $last->get($r['id']);

                return $before === null || ! self::ranAt($r)->startOfSecond()->isAfter($before->ran_at) ? [...$r, 'run_attempt' => $before->attempt ?? 1]
                    : [...$r, 'run_attempt' => $before->attempt + 1, 'run_started_at' => $before->ran_at->addSecond()->toIso8601String()];
            }, $runs);
        }

        return array_values(array_reverse(array_filter($runs, fn (array $r): bool => ! in_array(self::code($r), $seen, true))));
    }

    /**
     * @param  array<string, mixed>  $run
     * @return Outcome
     */
    private function take(CiClient $ci, AutomationSource $source, User $owner, array $run): array
    {
        if (! in_array($run['conclusion'] ?? null, self::FINISHED, true)) {
            return ['status' => 'skipped', 'reason' => 'not_finished'];
        }

        // CI hoặc tm allure push đã gửi lượt này rồi; đã xoá vào thùng rác thì cũng không đưa về lại
        $have = AutomationRun::withTrashed()->where('project_id', $source->project_id)->where('external_code', self::code($run))->value('id');

        if ($have !== null) {
            return ['status' => 'exists', 'automation_run_id' => (int) $have];
        }

        try {
            return $this->import($ci, $source, $owner, $run);
        } catch (ServiceError $e) {
            // token, quyền, giới hạn tần suất thì lượt nào cũng hỏng: dừng, lần sau thử lại
            if (in_array($e->reason, ['token_invalid', 'forbidden', 'rate_limited', 'not_api'], true) || ! $this->gaveUp($source, $run)) {
                throw $e;
            }

            return ['status' => 'failed', 'reason' => 'download'];
        } catch (ValidationException $e) {
            return ['status' => 'failed', 'reason' => 'unreadable', 'message' => (string) collect($e->errors())->flatten()->first()];
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'failed', 'reason' => 'crashed', 'message' => FailureLog::reason($e)];
        }
    }

    /**
     * Đếm số lần riêng lượt này không lấy được (artifact quá lớn, mạng chậm). Đủ số lần thì bỏ qua để các lượt sau còn được
     * lấy; người dùng bấm Lấy ngay thì thử lại từ đầu.
     *
     * @param  array<string, mixed>  $run
     */
    private function gaveUp(AutomationSource $source, array $run): bool
    {
        $key = "automation-fetch:tries:{$source->id}:".self::code($run);
        $tries = (int) Cache::get($key) + 1;

        if ($tries < self::TRIES) {
            Cache::put($key, $tries, now()->addDay());

            return false;
        }

        Cache::forget($key);

        return true;
    }

    /**
     * @param  array<string, mixed>  $run
     * @return Outcome
     */
    private function import(CiClient $ci, AutomationSource $source, User $owner, array $run): array
    {
        [$artifacts, $reason, $leftOut] = $this->artifacts($ci, $source, $run);

        if ($artifacts === []) {
            return ['status' => 'skipped', 'reason' => $reason];
        }

        $reader = new ArtifactReader($source->with_report);
        $unread = 0;

        foreach ($artifacts as $artifact) {
            $path = $reader->tempFile();

            try {
                $ci->download($source->repo, (int) $artifact['id'], $path);
            } catch (ServiceError $e) {
                // hết hạn giữa lúc liệt kê và lúc tải
                if (in_array($e->status, [404, 410], true)) {
                    $unread++;

                    continue;
                }

                throw $e;
            }

            $reader->add($path) || $unread++;
            @unlink($path);
        }

        $file = $reader->results();

        if ($file === null) {
            return $unread > 0 ? ['status' => 'failed', 'reason' => 'bad_artifact'] : ['status' => 'skipped', 'reason' => 'no_results'];
        }

        $project = $source->project;
        $report = new ReportFile($file, 'artifact', $project->code);
        $dropped = $report->onlyLinked();

        if ($report->tests === []) {
            return ['status' => 'skipped', 'reason' => 'no_match', 'dropped' => $dropped];
        }

        // file kết quả không ghi giờ thì lấy giờ của lượt chạy, không phải lúc tải về
        $report->startedAt ??= (int) self::ranAt($run)->getTimestampMs();

        if (is_string($run['head_sha'] ?? null)) {
            try {
                $report->addCode(fn (string $path): ?string => $ci->source($source->repo, $path, $run['head_sha']), self::cut($run['html_url'] ?? null, 500));
            } catch (ServiceError) {
                // không đọc được mã nguồn thì kết quả vẫn đủ, chỉ thiếu đoạn mã
            }
        }

        $stored = $this->service->store($project, $owner, $report, [
            'run_id' => self::code($run), 'name' => self::title($run), 'branch' => self::cut($run['head_branch'] ?? null, 255),
            'commit' => self::cut($run['head_sha'] ?? null, 64), 'ci_url' => self::cut($run['html_url'] ?? null, 500),
        ], source: $source->provider === 'gitlab' ? 'gitlab' : 'github');

        if ($stored['run'] === null) {
            return ['status' => 'failed', 'reason' => 'blocked', 'message' => $stored['batch']?->items()->value('message')];
        }

        if ($reader->report !== null) {
            $this->reports->attach($stored['run'], $reader->report, $owner);
        }

        return [
            'status' => 'imported', 'automation_run_id' => $stored['run']->id, 'kept' => count($report->tests), 'dropped' => $dropped,
            // bỏ bớt mà không nói thì người xem tưởng đủ, có khi thiếu đúng phần Fail
            'message' => $leftOut > 0 ? Str::of(__('automation.fetch_left_out', ['count' => $leftOut, 'max' => self::MAX_ARTIFACTS]))->value() : null,
        ];
    }

    /**
     * Artifact đáng tải của lượt này. Chạy lại thì GitHub trả cả artifact của lần trước: bỏ cái tạo trước khi lần này bắt đầu.
     *
     * @param  array<string, mixed>  $run
     * @return array{0: list<array<string, mixed>>, 1: string, 2: int} danh sách, lý do nếu trống, và số artifact không đọc
     */
    private function artifacts(CiClient $ci, AutomationSource $source, array $run): array
    {
        $started = self::at($run['run_started_at'] ?? $run['created_at']);
        $max = (int) config('ingest.github.artifact_max_mb') * 1024 * 1024;
        $named = array_filter($ci->artifacts($source->repo, (int) $run['id']), fn (array $a): bool => ($source->artifact === null ? $a['name'] !== 'github-pages' : Str::is($source->artifact, $a['name']))
            && ! (isset($a['created_at']) && self::at($a['created_at'])->isBefore($started)));
        $alive = array_filter($named, fn (array $a): bool => ! ($a['expired'] ?? false));
        $fit = array_filter($alive, fn (array $a): bool => (int) ($a['size_in_bytes'] ?? 0) <= $max);

        $taken = array_slice(array_values($fit), 0, self::MAX_ARTIFACTS);

        return [$taken, match (true) {
            $named === [] => 'no_artifact', $alive === [] => 'expired', default => 'too_big'
        }, count($alive) - count($taken)];
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  Outcome  $outcome
     */
    private function record(AutomationSource $source, array $run, array $outcome): void
    {
        $source->fetches()->create([
            'run_id' => (int) $run['id'], 'attempt' => (int) ($run['run_attempt'] ?? 1), 'title' => self::title($run), 'branch' => self::cut($run['head_branch'] ?? null, 255),
            'conclusion' => self::cut($run['conclusion'] ?? null, 30), 'url' => (string) self::cut($run['html_url'] ?? '', 500), 'ran_at' => self::ranAt($run),
            ...$outcome,
        ]);
    }

    /** @param  array<string, mixed>  $run */
    private static function ranAt(array $run): Carbon
    {
        return self::at($run['settled_at'] ?? $run['run_started_at'] ?? $run['created_at']);
    }

    /** Giờ của CI đổi ra UTC: GitLab tự dựng trả giờ kèm múi giờ (+07:00), còn cột ngày giờ lưu nguyên con số chứ không tự đổi */
    private static function at(string $time): Carbon
    {
        return Carbon::parse($time)->utc();
    }

    /** Ghi trạng thái hỏng; nhật ký chỉ một dòng cho mỗi lần chuyển sang hỏng, không phải mỗi 5 phút một dòng */
    private function failed(AutomationSource $source, string $reason): string
    {
        if ($source->error !== $reason) {
            FailureLog::record('automation', 'github_fetch_failed', ['repo' => $source->repo, 'reason' => self::text($source->provider, 'error.'.$reason)], $source->project);
        }

        $this->mark($source, $reason);

        return $reason;
    }

    /** Giờ hỏi gần nhất; không đổi updated_at, vì đó là lúc người dùng sửa cấu hình */
    private function mark(AutomationSource $source, ?string $error): void
    {
        AutomationSource::withoutTimestamps(fn () => $source->update(['checked_at' => now(), 'error' => $error]));
    }

    /** Kết quả ghi dưới tên người nối repo: người đó phải còn hoạt động và còn quyền */
    private function owner(AutomationSource $source): ?User
    {
        $user = $source->editor;

        return $user !== null && $user->disabled_at === null && $user->canInProject($source->project, 'test_run.manage') ? $user : null;
    }

    /** Tên file (playwright.yml) hoặc tên hiển thị của workflow → tên file */
    private function workflow(CiClient $ci, string $repo, ?string $wanted): ?string
    {
        if ($wanted === null) {
            return null;
        }

        $files = [];

        foreach ($ci->workflows($repo) as $w) {
            $file = basename((string) ($w['path'] ?? ''));
            $files[] = $file;

            if (strcasecmp($file, $wanted) === 0 || strcasecmp((string) ($w['name'] ?? ''), $wanted) === 0) {
                return $file;
            }
        }

        throw ValidationException::withMessages(['workflow' => __('automation.github.error.workflow', ['name' => $wanted, 'list' => implode(', ', array_slice($files, 0, 10)) ?: '-'])]);
    }

    /**
     * Repo public thì ai cũng xem được danh sách, nhưng tải artifact cần token có quyền Actions: kiểm ngay khi nối.
     *
     * @param  list<array<string, mixed>>  $runs
     */
    private function checkDownload(CiClient $ci, string $repo, array $runs): void
    {
        foreach ($runs as $run) {
            foreach ($ci->artifacts($repo, (int) $run['id']) as $artifact) {
                if ($artifact['expired'] ?? false) {
                    continue;
                }

                try {
                    $ci->checkDownload($repo, (int) $artifact['id']);
                } catch (ServiceError $e) {
                    throw in_array($e->status, [404, 410], true) ? new ServiceError('forbidden', $e->status) : $e;
                }

                return;
            }
        }
    }

    private static function client(string $provider, string $token, ?string $base): CiClient
    {
        return $provider === 'gitlab' ? new GitLab($token, $base) : new GitHub($token);
    }

    /** Câu riêng của GitLab nếu có, không thì dùng chung với GitHub. Giao diện chọn cùng cách (lib/ci.ts) */
    public static function text(string $provider, string $key): string
    {
        $own = "automation.{$provider}.{$key}";

        return Lang::has($own) ? __($own) : __("automation.github.{$key}");
    }

    private static function token(AutomationSource $source): ?string
    {
        try {
            return $source->getAttribute('token');
        } catch (DecryptException) {
            return null; // APP_KEY đã đổi
        }
    }

    private static function reason(ServiceError $e): string
    {
        return in_array($e->reason, ['token_invalid', 'forbidden', 'not_found', 'rate_limited', 'connection', 'not_api'], true) ? $e->reason : 'failed';
    }

    /** @param  array<string, mixed>  $run  cùng dạng với mã CI và tm allure push gửi: <run id>-<attempt> */
    private static function code(array $run): string
    {
        return $run['id'].'-'.($run['run_attempt'] ?? 1);
    }

    /** @param  array<string, mixed>  $run */
    private static function title(array $run): string
    {
        return mb_substr(trim(($run['name'] ?? 'CI').(isset($run['run_number']) ? " #{$run['run_number']}" : '')), 0, 255);
    }

    private static function cut(mixed $text, int $max): ?string
    {
        return is_string($text) && $text !== '' ? mb_substr($text, 0, $max) : null;
    }

    private function log(Project $project, User $user, string $event, AutomationSource $source): void
    {
        activity('automation')->causedBy($user)->performedOn($project)->event($event)->withProperties(['repo' => $source->repo, 'provider' => $source->provider])->log($event);
    }
}
