<?php

namespace App\Support;

final class GitHubRepo
{
    /** owner/name, hoặc địa chỉ https://github.com/owner/name(.git); null nếu không phải repo */
    public static function name(string $input): ?string
    {
        $input = (string) preg_replace('~^(?:https?://[^/]+/|git@[^:]+:)~i', '', trim($input));
        $input = (string) preg_replace('~(?:\.git)?/*$~i', '', $input);

        return preg_match('~^[\w.-]+/[\w.-]+$~', $input) ? $input : null;
    }
}
