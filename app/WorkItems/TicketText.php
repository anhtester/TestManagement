<?php

namespace App\WorkItems;

use App\Ingest\SecretScanner;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Quét mật khẩu, token trong chữ người dùng gõ vào ticket và comment, cùng bộ luật với bước nhập (docs/PLAN.md mục 9).
 * Khoá, token thật: luôn chặn. Chuỗi trông như mật khẩu: cảnh báo, người viết xác nhận là dữ liệu thử thì lưu.
 */
class TicketText
{
    /** @param  array<string, string|null>  $texts  trường => nội dung */
    public static function check(Request $request, array $texts): void
    {
        $suspect = null;

        foreach (array_filter($texts) as $field => $text) {
            foreach (SecretScanner::scan($text) as $secret) {
                $message = self::message($secret);

                if ($secret['certain']) {
                    throw ValidationException::withMessages([$field => $message]);
                }

                $suspect ??= $message;
            }
        }

        if ($suspect !== null && ! $request->boolean('accept_secret')) {
            throw ValidationException::withMessages(['secret' => $suspect]);
        }
    }

    /**
     * Chữ do máy gửi: không ai ngồi đó để xác nhận nên cứ nghi ngờ là chặn.
     *
     * @param  array<int|string, mixed>  $texts
     */
    public static function problem(array $texts): ?string
    {
        foreach (array_filter($texts, is_string(...)) as $text) {
            foreach (SecretScanner::scan($text) as $secret) {
                return self::message($secret);
            }
        }

        return null;
    }

    /** @param  array{kind: string, certain: bool, hint: string}  $secret */
    private static function message(array $secret): string
    {
        return __($secret['certain'] ? 'tickets.error.secret' : 'tickets.error.password', ['hint' => $secret['hint']]);
    }
}
