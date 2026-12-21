<?php

namespace App\WorkItems;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/** @mention: "@" + họ tên thành viên của project, như ô gợi ý điền vào. Chỉ thành viên project mới được nhắc tới. */
class Mentions
{
    /**
     * @param  list<int>  $picked  người đã chọn trong ô gợi ý, để phân biệt hai người trùng tên
     * @return list<int>
     */
    public static function find(Project $project, ?string $text, array $picked = []): array
    {
        if ($text === null || ! str_contains($text, '@')) {
            return [];
        }

        // trong `mã` thì @ là chữ thường
        $text = (string) preg_replace('/(`+)[\s\S]*?\1/u', ' ', $text);
        $found = [];

        /** @var Collection<string, Collection<int, User>> $byName */
        $byName = self::members($project)->groupBy('name')->sortByDesc(fn ($_, string $name) => mb_strlen($name));

        foreach ($byName as $name => $users) {
            // tên dài trước, và bỏ đi sau khi khớp: "@An Bình" không tính cả cho "An"
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])@'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu', ' ', $text, -1, $count);

            if ($count > 0) {
                $ids = array_values($users->map(fn (User $u): int => $u->id)->all());
                array_push($found, ...(array_values(array_intersect($ids, $picked)) ?: $ids));
            }
        }

        return $found;
    }

    /**
     * Thành viên giao việc và nhắc tên được: không lộ người dùng ngoài project.
     *
     * @return Collection<int, User>
     */
    public static function members(Project $project): Collection
    {
        return $project->members()->whereNull('users.disabled_at')->orderBy('users.name')->get()->unique('id')->values();
    }

    /**
     * Thành viên cho ô chọn người: tên trùng hay viết tắt vẫn nhận ra nhờ vai trò và email (mọi thành viên đã thấy ở tab Thành viên).
     *
     * @return Collection<int, array{id: int, name: string, email: string, avatar: string|null, roles: list<string>}>
     */
    public static function options(Project $project): Collection
    {
        return $project->members()->whereNull('users.disabled_at')->orderBy('users.name')->get()->groupBy('id')
            ->map(function (Collection $rows): array {
                /** @var User $user */
                $user = $rows->first();

                return [
                    'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'avatar' => $user->avatar,
                    'roles' => array_values($rows->pluck('project_role')->filter()->unique()->sort()->map(strval(...))->all()),
                ];
            })->values();
    }
}
