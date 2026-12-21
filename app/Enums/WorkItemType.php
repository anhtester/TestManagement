<?php

namespace App\Enums;

/** Loại ticket (docs/PLAN.md mục 4.1). Phân cấp: Epic → Story / Task / Bug → Subtask, không lồng sâu hơn. */
enum WorkItemType: string
{
    case Epic = 'epic';
    case Story = 'story';
    case Task = 'task';
    case Subtask = 'subtask';
    case Bug = 'bug';

    /**
     * Loại được làm cha; rỗng: không có cha.
     *
     * @return list<self>
     */
    public function parents(): array
    {
        return match ($this) {
            self::Epic => [],
            self::Subtask => [self::Story, self::Task, self::Bug],
            default => [self::Epic],
        };
    }

    public function createPermission(): string
    {
        return match ($this) {
            self::Epic, self::Story => 'epic_story.edit',
            self::Bug => 'bug.create',
            default => 'task.create',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
