<?php

namespace App\Automation;

use App\AiChat\GitHub;
use App\AiChat\GitHubError;
use App\Models\AutomationFetch;
use App\Models\AutomationRun;
use App\Models\AutomationSource;
use App\Models\Project;
use App\Models\User;
use App\Support\FailureLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Tự lấy kết quả automation từ GitHub Actions (docs/PLAN.md mục 4.4). Hệ thống chỉ gọi ra ngoài: cron hỏi GitHub có lượt chạy
 * nào vừa xong, tải artifact, ghi qua AutomationService như khi CI gửi tới. Nhờ vậy dùng được cả khi máy chủ không có địa chỉ
 * Internet, và lúc máy chủ tắt thì bật lên lấy bù. Mỗi lượt chạy (kể cả chạy lại) chỉ xét một lần, ghi ở automation_fetches.
 *
 * @phpstan-type Outcome array{status: string, reason?: string, message?: string|null, automation_run_id?: int|null, kept?: int, dropped?: int}
 */
class GitHubFetcher
{
    /** Trang danh sách lượt chạy đọc mỗi lần hỏi, 100 lượt một trang */
    private const PAGES = 3;

    /** GitHub giữ artifact tối đa 90 ngày: lượt cũ hơn không còn gì để lấy */
    private const MAX_DAYS = 90;

    private const MAX_ARTIFACTS = 20;

    /** Số lần thử một lượt chạy không tải được, rồi bỏ qua để các lượt sau không phải chờ */
    private const TRIES = 3;

    /** Lượt bị huỷ giữa chừng, bị bỏ qua thì không có kết quả đáng tin */
    private const FINISHED = ['success', 'failure', 'timed_out'];

    public function __construct(private AutomationService $service, private ReportStore $reports) {}

    /**
     * Nối dự án với repo automation. Token để trống thì giữ token cũ. Kiểm thật với GitHub trước khi lưu.
     *
     * @param  array{repo: string, branch: string|null, workflow: string|null, artifact: string|null, with_report: bool, token: string|null}  $data
     */
    public function configure(Project $project, User $user, array $data): AutomationSource
    {
        $current = AutomationSource::query()->where('project_id', $project->id)->first();
        $token = $data['token'] ?? null;
        $token = $token !== null && $token !== '' ? $token : ($current === null ? null : self::token($current));

        if ($token === null) {
            throw ValidationException::withMessages(['token' => __('automation.github.error.token_required')]);
        }

        $github = new GitHub($token);

        try {
            $login = (string) ($github->user()['login'] ?? '');
            $repo = (string) ($github->repo($data['repo'])['full_name'] ?? $data['repo']);
            $workflow = $this->workflow($github, $repo, $data['workflow']);
            $runs = $github->runs($repo, $workflow, $data['branch'], null, 5);
            $this->checkDownload($github, $repo, $runs);
        } catch (GitHubError $e) {
            throw ValidationException::withMessages([$e->reason === 'not_found' ? 'repo' : 'token' => __('automation.github.error.'.self::reason($e))]);
        }

        $source = $current ?? new AutomationSource(['project_id' => $project->id]);
        $source->fill([
            'repo' => $repo, 'branch' => $data['branch'], 'workflow' => $workflow, 'artifact' => $data['artifact'], 'with_report' => $data['with_report'],
            'token' => $token, 'token_hint' => '…'.Str::substr($token, -4), 'github_login' => $login !== '' ? $login : null, 'updated_by' => $user->id, 'error' => null,
        ]);

        if ($source->isDirty('repo')) {
            // bắt đầu từ lượt chạy mới nhất: nối xong là thấy kết quả, không kéo về cả lịch sử
            $source->since = isset($runs[0]['created_at']) ? Carbon::parse($runs[0]['created_at']) : now();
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
        $source->update(['is_active' => $on]);
        $this->log($source->project, $user, $on ? 'github_resumed' : 'github_paused', $source);
    }

    public function disconnect(AutomationSource $source, User $user): void
    {
        $source->delete();
        $this->log($source->project, $user, 'github_disconnected', $source);
    }

    /**
     * Hỏi GitHub một lần và lấy các lượt chạy chưa xét, cũ trước.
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

            $github = new GitHub($token);

            foreach (array_slice($this->pending($github, $source), 0, $limit) as $run) {
                $outcome = $this->take($github, $source, $owner, $run);
                $this->record($source, $run, $outcome);
                $done[match ($outcome['status']) {
                    'imported' => 'imported', 'failed' => 'failed', default => 'skipped'
                }]++;
            }

            $this->mark($source, null);

            return $done;
        } catch (GitHubError $e) {
            return [...$done, 'error' => $this->failed($source, self::reason($e))];
        } finally {
            $lock->release();
        }
    }

    /** @return list<array<string, mixed>> lượt chạy chưa xét, cũ trước */
    private function pending(GitHub $github, AutomationSource $source): array
    {
        $since = $source->since->max(now()->subDays(self::MAX_DAYS))->utc()->format('Y-m-d\TH:i:s\Z');
        $runs = [];

        for ($page = 1; $page <= self::PAGES; $page++) {
            $batch = $github->runs($source->repo, $source->workflow, $source->branch, $since, 100, $page);
            array_push($runs, ...$batch);

            if (count($batch) < 100) {
                break;
            }
        }

        $seen = $source->fetches()->whereIn('run_id', array_column($runs, 'id'))->get()->map(fn (AutomationFetch $f): string => "{$f->run_id}-{$f->attempt}")->all();

        return array_values(array_reverse(array_filter($runs, fn (array $r): bool => ! in_array(self::code($r), $seen, true))));
    }

    /**
     * @param  array<string, mixed>  $run
     * @return Outcome
     */
    private function take(GitHub $github, AutomationSource $source, User $owner, array $run): array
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
            return $this->import($github, $source, $owner, $run);
        } catch (GitHubError $e) {
            // token, quyền, giới hạn tần suất thì lượt nào cũng hỏng: dừng, lần sau thử lại
            if (in_array($e->reason, ['token_invalid', 'forbidden', 'rate_limited'], true) || ! $this->gaveUp($source, $run)) {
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
    private function import(GitHub $github, AutomationSource $source, User $owner, array $run): array
    {
        [$artifacts, $reason] = $this->artifacts($github, $source, $run);

        if ($artifacts === []) {
            return ['status' => 'skipped', 'reason' => $reason];
        }

        $reader = new ArtifactReader($source->with_report);
        $unread = 0;

        foreach ($artifacts as $artifact) {
            $path = $reader->tempFile();

            try {
                $github->download($source->repo, (int) $artifact['id'], $path);
            } catch (GitHubError $e) {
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

        $stored = $this->service->store($project, $owner, $report, [
            'run_id' => self::code($run), 'name' => self::title($run), 'branch' => self::cut($run['head_branch'] ?? null, 255),
            'commit' => self::cut($run['head_sha'] ?? null, 64), 'ci_url' => self::cut($run['html_url'] ?? null, 500),
        ], source: 'github');

        if ($stored['run'] === null) {
            return ['status' => 'failed', 'reason' => 'blocked', 'message' => $stored['batch']?->items()->value('message')];
        }

        if ($reader->report !== null) {
            $this->reports->attach($stored['run'], $reader->report, $owner);
        }

        return ['status' => 'imported', 'automation_run_id' => $stored['run']->id, 'kept' => count($report->tests), 'dropped' => $dropped];
    }

    /**
     * Artifact đáng tải của lượt này. Chạy lại thì GitHub trả cả artifact của lần trước: bỏ cái tạo trước khi lần này bắt đầu.
     *
     * @param  array<string, mixed>  $run
     * @return array{0: list<array<string, mixed>>, 1: string} danh sách, và lý do nếu trống
     */
    private function artifacts(GitHub $github, AutomationSource $source, array $run): array
    {
        $started = Carbon::parse($run['run_started_at'] ?? $run['created_at']);
        $max = (int) config('ingest.github.artifact_max_mb') * 1024 * 1024;
        $named = array_filter($github->artifacts($source->repo, (int) $run['id']), fn (array $a): bool => ($source->artifact === null ? $a['name'] !== 'github-pages' : Str::is($source->artifact, $a['name']))
            && ! (isset($a['created_at']) && Carbon::parse($a['created_at'])->isBefore($started)));
        $alive = array_filter($named, fn (array $a): bool => ! ($a['expired'] ?? false));
        $fit = array_filter($alive, fn (array $a): bool => (int) ($a['size_in_bytes'] ?? 0) <= $max);

        return [array_slice(array_values($fit), 0, self::MAX_ARTIFACTS), match (true) {
            $named === [] => 'no_artifact', $alive === [] => 'expired', default => 'too_big'
        }];
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  Outcome  $outcome
     */
    private function record(AutomationSource $source, array $run, array $outcome): void
    {
        $source->fetches()->create([
            'run_id' => (int) $run['id'], 'attempt' => (int) ($run['run_attempt'] ?? 1), 'title' => self::title($run), 'branch' => self::cut($run['head_branch'] ?? null, 255),
            'conclusion' => self::cut($run['conclusion'] ?? null, 30), 'url' => (string) self::cut($run['html_url'] ?? '', 500), 'ran_at' => Carbon::parse($run['run_started_at'] ?? $run['created_at']),
            ...$outcome,
        ]);
    }

    /** Ghi trạng thái hỏng; nhật ký chỉ một dòng cho mỗi lần chuyển sang hỏng, không phải mỗi 5 phút một dòng */
    private function failed(AutomationSource $source, string $reason): string
    {
        if ($source->error !== $reason) {
            FailureLog::record('automation', 'github_fetch_failed', ['repo' => $source->repo, 'reason' => __('automation.github.error.'.$reason)], $source->project);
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
    private function workflow(GitHub $github, string $repo, ?string $wanted): ?string
    {
        if ($wanted === null) {
            return null;
        }

        $files = [];

        foreach ($github->workflows($repo) as $w) {
            $file = basename((string) ($w['path'] ?? ''));
            $files[] = $file;

            if (strcasecmp($file, $wanted) === 0 || strcasecmp((string) ($w['name'] ?? ''), $wanted) === 0) {
                return $file;
            }
        }

        throw ValidationException::withMessages(['workflow' => __('automation.github.error.workflow', ['name' => $wanted, 'list' => implode(', ', array_slice($files, 0, 10)) ?: '—'])]);
    }

    /**
     * Repo public thì ai cũng xem được danh sách, nhưng tải artifact cần token có quyền Actions: kiểm ngay khi nối.
     *
     * @param  list<array<string, mixed>>  $runs
     */
    private function checkDownload(GitHub $github, string $repo, array $runs): void
    {
        foreach ($runs as $run) {
            foreach ($github->artifacts($repo, (int) $run['id']) as $artifact) {
                if ($artifact['expired'] ?? false) {
                    continue;
                }

                try {
                    $github->checkDownload($repo, (int) $artifact['id']);
                } catch (GitHubError $e) {
                    throw in_array($e->status, [404, 410], true) ? new GitHubError('forbidden', $e->status) : $e;
                }

                return;
            }
        }
    }

    private static function token(AutomationSource $source): ?string
    {
        try {
            return $source->getAttribute('token');
        } catch (DecryptException) {
            return null; // APP_KEY đã đổi
        }
    }

    private static function reason(GitHubError $e): string
    {
        return in_array($e->reason, ['token_invalid', 'forbidden', 'not_found', 'rate_limited', 'connection'], true) ? $e->reason : 'failed';
    }

    /** @param  array<string, mixed>  $run  cùng dạng với mã CI và tm allure push gửi: <run id>-<attempt> */
    private static function code(array $run): string
    {
        return $run['id'].'-'.($run['run_attempt'] ?? 1);
    }

    /** @param  array<string, mixed>  $run */
    private static function title(array $run): string
    {
        return mb_substr(trim(($run['name'] ?? 'GitHub Actions').(isset($run['run_number']) ? " #{$run['run_number']}" : '')), 0, 255);
    }

    private static function cut(mixed $text, int $max): ?string
    {
        return is_string($text) && $text !== '' ? mb_substr($text, 0, $max) : null;
    }

    private function log(Project $project, User $user, string $event, AutomationSource $source): void
    {
        activity('automation')->causedBy($user)->performedOn($project)->event($event)->withProperties(['repo' => $source->repo])->log($event);
    }
}
