<?php

namespace App\Ingest;

/**
 * Tìm giá trị trông như bí mật trước khi ghi (rule hop-dong-du-lieu: không ghi bí mật thật vào tài liệu).
 * Hai mức:
 * - chắc chắn (khoá, token có chữ ký, mật khẩu trong URL): luôn chặn, không ai bỏ qua được;
 * - nghi ngờ (mật khẩu ghi cạnh chữ "Password"): chặn, trừ khi người tải file xác nhận là dữ liệu thử.
 *   Test case đăng nhập cố ý ghi mật khẩu sai nên không thể chặn cứng.
 * Không bao giờ trả về giá trị đầy đủ: chỉ vài ký tự đầu để người dùng tìm ra chỗ cần sửa.
 */
class SecretScanner
{
    private const CERTAIN = [
        // JWT phải có phần chữ ký; token alg=none trong test case bảo mật không phải bí mật
        'jwt' => '/\beyJ[\w-]{8,}\.[\w-]{8,}\.[\w-]{16,}/',
        'aws' => '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
        'github' => '/\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_\w{40,})/',
        'gitlab' => '/\bgl(?:pat|oas|dt|rt|cbt|ptt|ft|soat|agent|imt)-[\w.-]{20,}/',
        'atlassian' => '/\bAT(?:ATT|CTT|BB)[A-Za-z0-9_=-]{24,}/',
        'api_key' => '/\b(?:sk-[A-Za-z0-9_-]{20,}|AIza[\w-]{35}|xox[abprs]-[A-Za-z0-9-]{10,})/',
        'tm_token' => '/\b(?:\d+\|)?tm_[A-Za-z0-9]{30,}/',
        'private_key' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        'bearer' => '/\bBearer\s+(?!eyJ)(?=[\w.~+\/-]*\d)[\w.~+\/-]{24,}/i',
        'url_password' => '~://[^/\s:@`<>{}]+:(?![<{*$…])[^/\s@`<>{}]{3,}@~u',
    ];

    private const PASSWORD = '/(?:password|passwd|pwd|mật khẩu|passcode|client[_ ]secret|api[_ ]?key)[^\n:=|<]{0,20}[:=]\s*["\'`*]*([^\s`"\'|,;]{8,64})/iu';

    /** Chữ cho thấy đây là dữ liệu thử, không phải mật khẩu thật */
    private const OBVIOUSLY_FAKE = '/^(?:abc|pass|matkhau|qwerty)|sai|wrong|invalid|fake|dummy|test|auto|demo|example|sample|123456/iu';

    /**
     * @return list<array{kind: string, certain: bool, hint: string}>
     */
    public static function scan(string $text): array
    {
        $found = [];

        foreach (self::CERTAIN as $kind => $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $found[] = ['kind' => $kind, 'certain' => true, 'hint' => $kind === 'url_password' ? '://…:•••@' : self::mask($m[0])];
            }
        }

        if (preg_match_all(self::PASSWORD, $text, $matches)) {
            foreach (array_unique($matches[1]) as $value) {
                if (self::looksReal($value)) {
                    $found[] = ['kind' => 'password', 'certain' => false, 'hint' => self::mask($value)];
                }
            }
        }

        return $found;
    }

    /** Che mọi giá trị trông như bí mật; dùng cho chữ của agent, nơi chặn cả dòng thì mất nhật ký. */
    public static function redact(string $text): string
    {
        foreach (self::CERTAIN as $kind => $pattern) {
            $text = (string) preg_replace($pattern, $kind === 'url_password' ? '://•••@' : '•••', $text);
        }

        return (string) preg_replace_callback(self::PASSWORD, fn (array $m): string => self::looksReal($m[1]) ? str_replace($m[1], '•••', $m[0]) : $m[0], $text);
    }

    private static function looksReal(string $value): bool
    {
        return preg_match('/\p{L}/u', $value) && preg_match('/\d/', $value)
            // chỗ giữ chỗ: <PASSWORD>, {{pw}}, $PW, •••, …
            && ! preg_match('/[<>{}$…•*()\[\]]/u', $value)
            // tên biến môi trường: ADMIN_PASSWORD_2
            && ! preg_match('/^[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+$/', $value)
            && ! preg_match(self::OBVIOUSLY_FAKE, $value);
    }

    private static function mask(string $value): string
    {
        return mb_substr($value, 0, 3).'•••';
    }
}
