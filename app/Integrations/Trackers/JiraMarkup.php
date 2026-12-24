<?php

namespace App\Integrations\Trackers;

/**
 * Markdown ↔ wiki markup của Jira (REST API v2 nhận và trả chuỗi này ở Jira Cloud lẫn Jira tự dựng). Chỉ lo các cú pháp thường
 * gặp trong mô tả bug: tiêu đề, đậm, gạch ngang, mã, danh sách, bảng, link, ảnh, trích dẫn. Cú pháp khác giữ nguyên chữ.
 */
final class JiraMarkup
{
    /** @var list<string> đoạn đã đổi xong, không đụng tới nữa */
    private array $kept = [];

    public static function fromMarkdown(string $text): string
    {
        return (new self)->toJira(str_replace("\r\n", "\n", $text));
    }

    public static function toMarkdown(string $text): string
    {
        return (new self)->toMd(str_replace("\r\n", "\n", $text));
    }

    private function toJira(string $text): string
    {
        $text = $this->replace('/^[ \t]*(`{3,}|~{3,})[ \t]*([\w+#-]*)[^\n]*\n(.*?)\n?^[ \t]*\1[ \t]*$/msu', fn (array $m): string => $this->keep('{code'.self::language($m[2]).'}'."\n{$m[3]}\n{code}"), $text);
        $text = $this->replace('/`([^`\n]+)`/u', fn (array $m): string => $this->keep('{{'.str_replace(['{', '}'], ['\{', '\}'], $m[1]).'}}'), $text);
        $text = $this->replace('/!?\[([^\]\n]*)\]\((https?:[^)\s]+)(?:\s+"[^"]*")?\)/u', fn (array $m): string => $this->keep($m[1] === '' ? "[{$m[2]}]" : '['.str_replace(['|', ']'], ' ', $m[1])."|{$m[2]}]"), $text);
        $text = $this->replace('/<(https?:[^>\s]+)>/u', fn (array $m): string => $this->keep("[{$m[1]}]"), $text);
        $text = $this->replace('~<br\s*/?>~i', fn (): string => $this->keep('\\\\ '), $text);
        // ngoặc nhọn là macro của Jira
        $text = str_replace(['{', '}'], ['\{', '\}'], $text);
        $text = $this->replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', fn (array $m): string => $this->keep('*').$m[1].$this->keep('*'), $text);
        $text = $this->replace('/~~(?=\S)(.+?)(?<=\S)~~/u', fn (array $m): string => $this->keep('-').$m[1].$this->keep('-'), $text);
        // *nghiêng* của Markdown là đậm bên Jira
        $text = $this->replace('/(?<![\w*])\*(?=[^\s*])([^*\n]+?)(?<=\S)\*(?![\w*])/u', fn (array $m): string => '_'.$m[1].'_', $text);
        $lines = [];
        $previousTable = false;

        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^\s*\|?(?:\s*:?-{3,}:?\s*\|)+(?:\s*:?-{3,}:?\s*)?$/', $line)) {
                // dòng gạch của bảng: dòng ngay trước nó là tiêu đề
                if ($previousTable) {
                    $header = array_pop($lines);
                    $lines[] = '||'.implode('||', self::cells($header)).'||';
                }

                continue;
            }

            $previousTable = preg_match('/^\s*\|.*\|\s*$/', $line) === 1;
            $lines[] = match (true) {
                $previousTable => '|'.implode('|', self::cells($line)).'|',
                preg_match('/^(#{1,6})\s+(.*?)\s*#*$/u', $line, $m) === 1 => 'h'.strlen($m[1]).". {$m[2]}",
                preg_match('/^(\s*)[-*+]\s+(.*)$/u', $line, $m) === 1 => str_repeat('*', self::depth($m[1])).' '.$m[2],
                preg_match('/^(\s*)\d+[.)]\s+(.*)$/u', $line, $m) === 1 => str_repeat('#', self::depth($m[1])).' '.$m[2],
                preg_match('/^>\s?(.*)$/u', $line, $m) === 1 => "bq. {$m[1]}",
                preg_match('/^\s*(?:-{3,}|\*{3,}|_{3,})\s*$/', $line) === 1 => '----',
                default => $line,
            };
        }

        return $this->release(implode("\n", $lines));
    }

    private function toMd(string $text): string
    {
        $text = $this->replace('/\{(code|noformat)(?::([^}\n]*))?\}\n?(.*?)\n?\{\1\}/su', function (array $m): string {
            $language = preg_match('/(?:^|\|)(?:language=)?([\w+#-]+)(?:\||$)/', $m[2], $l) ? $l[1] : '';

            return $this->keep("\n```{$language}\n{$m[3]}\n```\n");
        }, $text);
        $text = $this->replace('/\{\{(.+?)\}\}/u', fn (array $m): string => $this->keep('`'.str_replace(['\{', '\}'], ['{', '}'], $m[1]).'`'), $text);
        $text = $this->replace('/\[([^\]|\n]*)\|(https?:[^\]|\s]+)(?:\|[^\]]*)?\]/u', fn (array $m): string => $this->keep("[{$m[1]}]({$m[2]})"), $text);
        $text = $this->replace('/\[(https?:[^\]|\s]+)\]/u', fn (array $m): string => $this->keep("<{$m[1]}>"), $text);
        // ảnh đính kèm nằm bên Jira, chỉ còn tên file
        $text = $this->replace('/!([^!\s|][^!\n|]*\.\w{2,5})(?:\|[^!\n]*)?!/u', fn (array $m): string => $this->keep("`{$m[1]}`"), $text);
        $text = (string) preg_replace(['/\{(?:color|panel|quote|expand|anchor)(?::[^}\n]*)?\}/u', '/\\\\{2}\s?/', '/\\\\([{}\[\]*_|!-])/'], ['', "\n", '$1'], $text);
        $text = (string) preg_replace('/(?<![\w*])\*(?=[^\s*])([^*\n]+?)(?<=\S)\*(?![\w*])/u', '**$1**', $text);
        $lines = [];

        foreach (explode("\n", $text) as $line) {
            $trimmed = trim($line);

            if (str_starts_with($trimmed, '||')) {
                $cells = array_map(trim(...), explode('||', trim($trimmed, '|')));
                array_push($lines, '| '.implode(' | ', $cells).' |', '|'.str_repeat('---|', count($cells)));

                continue;
            }

            $lines[] = match (true) {
                preg_match('/^h([1-6])\.\s*(.*)$/u', $trimmed, $m) === 1 => str_repeat('#', (int) $m[1])." {$m[2]}",
                preg_match('/^([*-]+)\s+(.*)$/u', $trimmed, $m) === 1 && $trimmed[0] !== '-' || preg_match('/^(-)\s+(.*)$/u', $trimmed, $m) === 1 => str_repeat('  ', strlen($m[1]) - 1)."- {$m[2]}",
                preg_match('/^([#*]*#)\s+(.*)$/u', $trimmed, $m) === 1 => str_repeat('   ', strlen($m[1]) - 1)."1. {$m[2]}",
                preg_match('/^bq\.\s*(.*)$/u', $trimmed, $m) === 1 => "> {$m[1]}",
                $trimmed === '----' => '---',
                default => $line,
            };
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $this->release(implode("\n", $lines))));
    }

    /** @param  callable(array<int, string>): string  $with */
    private function replace(string $pattern, callable $with, string $text): string
    {
        // chữ không phải UTF-8 thì preg trả null: giữ nguyên còn hơn mất cả mô tả
        return preg_replace_callback($pattern, $with, $text) ?? $text;
    }

    private function keep(string $text): string
    {
        $this->kept[] = $text;

        return "\x02".(count($this->kept) - 1)."\x03";
    }

    private function release(string $text): string
    {
        // đoạn đã giữ có thể chứa đoạn khác (mã trong ô bảng)
        for ($i = 0; $i < 3 && str_contains($text, "\x02"); $i++) {
            $text = (string) preg_replace_callback('/\x02(\d+)\x03/', fn (array $m): string => $this->kept[(int) $m[1]] ?? '', $text);
        }

        return $text;
    }

    private static function language(string $name): string
    {
        $name = strtolower(['js' => 'javascript', 'ts' => 'javascript', 'sh' => 'bash'][$name] ?? $name);

        // Jira báo lỗi ngay trong mô tả khi không biết ngôn ngữ
        return in_array($name, ['java', 'javascript', 'json', 'python', 'php', 'sql', 'xml', 'html', 'css', 'bash', 'yaml'], true) ? ":{$name}" : '';
    }

    /** Hai dấu cách một bậc */
    private static function depth(string $indent): int
    {
        return min(5, intdiv(strlen(str_replace("\t", '  ', $indent)), 2) + 1);
    }

    /** @return list<string> */
    private static function cells(string $line): array
    {
        $parts = preg_split('/(?<!\\\\)\|/', (string) preg_replace('/^\s*\||\|\s*$/', '', $line)) ?: [];

        // ô trống làm Jira dính hai ô lại
        return array_map(fn (string $c): string => trim($c) === '' ? ' ' : trim($c), $parts);
    }
}
