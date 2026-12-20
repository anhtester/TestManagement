<?php

namespace App\Enums;

/** Chỉ ba nền tảng (hợp đồng repo skills); Android / iOS phân biệt bằng tag @Android / @iOS. */
enum Platform: string
{
    case Web = 'web';
    case Mobile = 'mobile';
    case Api = 'api';
}
