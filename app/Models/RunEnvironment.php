<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Môi trường (Staging, UAT…) hoặc thiết bị / trình duyệt (Chrome, iPhone 15…) dùng lại khi tạo lần chạy.
 * Tích nhiều mục thì tạo mỗi tổ hợp một lần chạy (như Configuration của TestRail).
 *
 * @property int $id
 * @property int $project_id
 * @property string $kind environment | device
 * @property string $name
 * @property int $position
 */
#[Fillable(['project_id', 'kind', 'name', 'position'])]
class RunEnvironment extends Model
{
    public const KINDS = ['environment', 'device'];
}
