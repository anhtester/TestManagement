<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Requirement bị một change request thêm, sửa hay bỏ. Nối theo REQ ID, không theo id.
 *
 * @property int $id
 * @property int $change_request_id
 * @property string $req_key
 * @property string $kind
 */
#[Fillable(['change_request_id', 'req_key', 'kind'])]
class ChangeRequestRequirement extends Model
{
    public const KINDS = ['added', 'changed', 'removed', 'unverified'];

    public $timestamps = false;
}
