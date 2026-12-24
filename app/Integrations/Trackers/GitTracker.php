<?php

namespace App\Integrations\Trackers;

use App\Enums\WorkItemType;
use App\Integrations\ServiceError;
use Carbon\CarbonInterface;

/** Phần chung của GitLab Issues và GitHub Issues: issue chỉ có mở và đóng, mô tả là Markdown, loại bug nhận bằng nhãn. */
abstract class GitTracker implements Tracker
{
    private const BUG_LABELS = ['bug', 'lỗi', 'defect', 'type::bug', 'type: bug', 'kind/bug'];

    /** @return list<array<string, mixed>> một trang issue */
    abstract protected function page(int $page, ?CarbonInterface $since, ?string $labels, bool $open): array;

    /** @param  array<string, mixed>  $data */
    abstract protected function issue(array $data): RemoteIssue;

    public function group(string $local): string
    {
        return $local === 'done' ? 'done' : 'todo';
    }

    public function reference(string $input): ?string
    {
        if (! preg_match('~^(?:#|(?<project>.+?)/(?:-/)?(?:issues|work_items)/)?(?<id>\d{1,10})(?:[/?#].*)?$~', trim($input), $m)) {
            return null;
        }

        // link của repo khác: lấy mỗi con số thì nối nhầm sang issue cùng số ở đây
        if ($m['project'] !== '' && ! $this->owns($m['project'])) {
            throw new ServiceError('other_target');
        }

        return $m['id'];
    }

    /** Địa chỉ (phần đứng trước /issues/…) có phải của project đang nối không */
    abstract protected function owns(string $address): bool;

    public function changed(CarbonInterface $since): array
    {
        return $this->read($since, null, false, self::LIMIT);
    }

    public function importable(?string $filter, ?CarbonInterface $since, int $limit): array
    {
        $labels = implode(',', array_filter(array_map(trim(...), explode(',', (string) $filter))));

        return $this->read($since, $labels === '' ? null : $labels, true, $limit);
    }

    /** @return list<RemoteIssue> */
    private function read(?CarbonInterface $since, ?string $labels, bool $open, int $limit): array
    {
        $found = [];

        for ($page = 1; count($found) < $limit; $page++) {
            $batch = $this->page($page, $since, $labels, $open);
            // GitHub coi pull request cũng là issue
            array_push($found, ...array_map($this->issue(...), array_values(array_filter($batch, fn (array $i): bool => ! isset($i['pull_request'])))));

            if (count($batch) < 100) {
                break;
            }
        }

        return array_slice($found, 0, $limit);
    }

    /** @param  list<mixed>  $labels */
    protected static function type(array $labels): WorkItemType
    {
        $names = array_map(fn (mixed $l): string => mb_strtolower((string) (is_array($l) ? $l['name'] ?? '' : $l)), $labels);

        return array_intersect($names, self::BUG_LABELS) === [] ? WorkItemType::Task : WorkItemType::Bug;
    }

    protected static function time(CarbonInterface $since): string
    {
        return $since->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Chữ của mình gửi sang nơi khác: @tên không được gọi trúng người lạ, dòng "/close" không được chạy thành lệnh của GitLab */
    protected static function harmless(string $markdown): string
    {
        return (string) preg_replace(['/(?<![\w`\/.@])@(?=\w)/u', '~^([ \t]*)/(?=[a-z])~mu'], ["@\u{200B}", "$1\u{200B}/"], $markdown);
    }

    /** Tên miền khác, hoặc cùng tên miền mà khác project, đều là nơi khác; không ghi tên miền thì chỉ so tên project */
    protected static function same(string $address, ?string $name, string $host, string $target): bool
    {
        $given = preg_match('~^https?://~i', $address) ? strtolower((string) parse_url($address, PHP_URL_HOST)) : null;

        return in_array($given, [null, $host, "www.{$host}"], true) && strcasecmp((string) $name, $target) === 0;
    }

    protected static function noIssues(string $service): ServiceError
    {
        return new ServiceError('issues_off', 0, $service);
    }
}
