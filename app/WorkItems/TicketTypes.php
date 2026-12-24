<?php

namespace App\WorkItems;

use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\TicketType;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Bộ loại ticket của một dự án: 5 loại sẵn có (WorkItemType) và loại dự án tự thêm, chạy như Task.
 * "Khoá loại" là giá trị của WorkItemType hoặc khoá của loại tự thêm; web, API, MCP đều dùng khoá này.
 */
final class TicketTypes
{
    public const MAX = 20;

    /** Tên khác của loại sẵn có, đã bỏ dấu và ký tự ngăn cách */
    private const SYNONYMS = [
        'epic' => ['epic'],
        'story' => ['story', 'userstory', 'cauchuyen', 'cauchuyennguoidung'],
        'task' => ['task', 'congviec', 'nhiemvu', 'tacvu'],
        'subtask' => ['subtask', 'congvieccon', 'nhiemvucon', 'tacvucon'],
        'bug' => ['bug', 'loi', 'defect'],
    ];

    /** Icon và màu gợi ý khi loại được thêm tự động: từ có trong tên (đã bỏ dấu) => [icon, màu] */
    private const LOOKS = [
        'design' => ['palette', 'pink'], 'thietke' => ['palette', 'pink'], 'test' => ['flask', 'orange'], 'kiemthu' => ['flask', 'orange'],
        'improvement' => ['trending-up', 'teal'], 'caitien' => ['trending-up', 'teal'], 'feature' => ['star', 'amber'], 'tinhnang' => ['star', 'amber'],
        'idea' => ['lightbulb', 'amber'], 'ytuong' => ['lightbulb', 'amber'], 'spike' => ['compass', 'indigo'], 'research' => ['search', 'indigo'], 'nghiencuu' => ['search', 'indigo'],
        'doc' => ['file-text', 'blue'], 'tailieu' => ['file-text', 'blue'], 'incident' => ['shield', 'red'], 'suco' => ['shield', 'red'],
        'support' => ['help', 'teal'], 'hotro' => ['help', 'teal'], 'question' => ['help', 'indigo'], 'cauhoi' => ['help', 'indigo'],
        'deploy' => ['rocket', 'purple'], 'release' => ['rocket', 'purple'], 'refactor' => ['refresh', 'teal'], 'maintenance' => ['wrench', 'orange'], 'baotri' => ['wrench', 'orange'],
        'chore' => ['wrench', 'orange'], 'meeting' => ['users', 'indigo'], 'hop' => ['users', 'indigo'],
    ];

    /** @param  Collection<int, TicketType>  $all */
    private function __construct(public readonly Project $project, public readonly Collection $all) {}

    public static function for(Project $project): self
    {
        if (! $project->relationLoaded('ticketTypes')) {
            $project->load('ticketTypes');
        }

        return new self($project, $project->ticketTypes);
    }

    public function get(?string $key): ?TicketType
    {
        return $key === null ? null : $this->all->firstWhere('key', $key);
    }

    /** @return list<string> khoá của loại tự thêm */
    public function keys(): array
    {
        return array_values(array_map(fn (TicketType $t): string => $t->key, $this->all->all()));
    }

    /** @return list<array{key: string, name: string}> mọi loại dùng được trong dự án, cho API và MCP */
    public function options(): array
    {
        return array_map(fn (string $key): array => ['key' => $key, 'name' => $this->label($key)], [...WorkItemType::values(), ...$this->keys()]);
    }

    /** Loại nền quyết định quyền và phân cấp; loại tự thêm là Task. Khoá lạ thì null. */
    public function base(?string $key): ?WorkItemType
    {
        return $key === null ? null : (WorkItemType::tryFrom($key) ?? ($this->get($key) === null ? null : WorkItemType::Task));
    }

    /** Tên hiện cho người dùng */
    public function label(string $key, ?string $locale = null): string
    {
        return $this->get($key)->name ?? __("tickets.type.{$key}", [], $locale);
    }

    /**
     * Tên, icon, màu của loại tự thêm, cho màn không nạp cả bộ loại (Tổng quan, mốc release); loại sẵn có: null.
     *
     * @return array{name: string, icon: string, color: string}|null
     */
    public function info(string $key): ?array
    {
        $t = $this->get($key);

        return $t === null ? null : ['name' => $t->name, 'icon' => $t->icon, 'color' => $t->color];
    }

    /** Khoá loại từ khoá hoặc tên do API, MCP, file, Jira gửi tới; không phân biệt hoa thường, dấu, khoảng trắng. */
    public function resolve(string $value): ?string
    {
        $value = trim($value);

        if ($this->base($value) !== null) {
            return $value;
        }

        $name = self::normal($value);

        if ($name === '') {
            return null;
        }

        // loại dự án đặt trùng tên gọi khác của loại sẵn có không tạo được, nên thứ tự nào cũng cho cùng kết quả
        foreach (self::SYNONYMS as $key => $names) {
            if (in_array($name, $names, true)) {
                return $key;
            }
        }

        return $this->all->first(fn (TicketType $t): bool => self::normal($t->name) === $name)?->key;
    }

    /**
     * Khớp loại theo tên; chưa có thì thêm loại mới vào dự án (người dùng yêu cầu 25-12-2026). Không có quyền thêm, hoặc
     * dự án đã đủ số loại, thì dùng Task.
     *
     * @return array{key: string, added: bool, missed: 'permission'|'limit'|null}
     */
    public function ensure(string $value, User $user): array
    {
        $key = $this->resolve($value);

        if ($key !== null) {
            return ['key' => $key, 'added' => false, 'missed' => null];
        }

        $missed = self::normal($value) === '' || ! $user->canInProject($this->project, 'module.manage') ? 'permission' : ($this->all->count() >= self::MAX ? 'limit' : null);

        if ($missed !== null) {
            return ['key' => WorkItemType::Task->value, 'added' => false, 'missed' => $missed];
        }

        $name = mb_substr((string) preg_replace('/\s+/u', ' ', trim($value)), 0, 60);
        [$icon, $color] = self::look($name);

        return ['key' => $this->add(['name' => $name, 'description' => null, 'icon' => $icon, 'color' => $color], $user)->key, 'added' => true, 'missed' => null];
    }

    /** @param  array{name: string, description: string|null, icon: string, color: string}  $data */
    public function add(array $data, User $user): TicketType
    {
        $type = TicketType::create([
            ...$data, 'project_id' => $this->project->id, 'key' => $this->newKey($data['name']), 'position' => (int) $this->all->max('position') + 1,
        ]);
        $this->project->unsetRelation('ticketTypes');
        self::log($user, $this->project, 'type_created', ['type' => $type->name]);

        return $type;
    }

    /**
     * Lọc ticket theo khoá hoặc tên loại; Task chỉ gồm Task thường.
     *
     * @param  Builder<WorkItem>  $query
     */
    public function filter(Builder $query, string $value): void
    {
        $key = $this->resolve($value);

        if ($key === null) {
            $query->whereRaw('1 = 0');
        } elseif ($this->get($key) !== null) {
            $query->where('custom_type', $key);
        } else {
            $query->where('type', $key)->whereNull('custom_type');
        }
    }

    /**
     * @param  array<string, string|int|null>  $new
     * @param  array<string, string>  $old
     */
    public static function log(User $user, Project $project, string $event, array $new, array $old = []): void
    {
        activity('project')->causedBy($user)->performedOn($project)->event($event)
            ->withChanges(array_filter(['attributes' => $new, 'old' => $old]))->log($event);
    }

    private static function normal(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', Search::plain($name));
    }

    /** @return array{string, string} */
    private static function look(string $name): array
    {
        $plain = self::normal($name);

        foreach (self::LOOKS as $word => $look) {
            if (str_contains($plain, $word)) {
                return $look;
            }
        }

        return ['shapes', 'indigo'];
    }

    /** Khoá đọc được cho API: "Cải tiến" → cai_tien; trùng thì thêm số */
    private function newKey(string $name): string
    {
        $base = Str::limit(Str::slug(Str::ascii($name), '_'), 16, '') ?: 'type';
        $key = $base;

        for ($n = 2; $this->base($key) !== null; $n++) {
            $key = "{$base}_{$n}";
        }

        return $key;
    }
}
