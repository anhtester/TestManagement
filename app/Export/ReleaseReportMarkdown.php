<?php

namespace App\Export;

use App\Models\Milestone;
use App\Models\Project;
use App\Reports\ReleaseReport;

/**
 * Báo cáo go / no-go của một mốc release ra file Markdown, theo khung "Báo Cáo Tổng Hợp Kiểm Thử" của repo skills
 * (skills-test-summary-reporter): khuyến nghị, tiêu chí exit, kết quả theo module × nền tảng, checklist, lỗi, độ phủ.
 * File là tài liệu của repo skills nên viết tiếng Việt, ngày dd-mm-yyyy, như các báo cáo trong docs/.
 */
final class ReleaseReportMarkdown
{
    private const VERDICT = [
        'go' => '🟢 GO', 'conditional' => '🟡 GO CÓ ĐIỀU KIỆN', 'no_go' => '🔴 NO-GO', 'no_data' => '⬜ CHƯA CÓ DỮ LIỆU',
    ];

    private const STATUS = [
        'met' => '✅ Đạt', 'unmet' => '❌ Không đạt', 'not_met' => '❌ Không đạt', 'waived' => '🟡 Ngoại lệ đã duyệt',
        'pending' => '⏳ Chờ đánh giá', 'no_data' => '⬜ Chưa có dữ liệu',
    ];

    private const SEVERITY = ['critical' => '🔴 Critical', 'major' => '🟠 Major', 'minor' => '🟡 Minor', 'trivial' => '🟢 Trivial'];

    private const PLATFORM = ['web' => 'Web', 'mobile' => 'Mobile', 'api' => 'API'];

    /** @param  array<string, mixed>  $r  ReleaseReport::build */
    public static function render(Project $project, Milestone $milestone, array $r): string
    {
        $date = fn ($d) => $d?->format('d-m-Y') ?? '-';
        $cell = fn (mixed $v): string => str_replace(['|', "\r\n", "\n"], ['\\|', '<br>', '<br>'], trim((string) $v)) ?: '-';
        $rate = fn (?float $v): string => $v === null ? '-' : self::number($v).'%';
        $L = [
            "# Báo Cáo Tổng Hợp Kiểm Thử - {$project->name} · {$milestone->name}", '',
            '| | |', '|---|---|',
            '| Dự án | '.$cell($project->code.' · '.$project->name).' |',
            '| Mốc | '.$cell($milestone->name.($milestone->version ? " ({$milestone->version})" : '')).' |',
            '| Khoảng thời gian | '.$date($milestone->starts_on).' → '.$date($milestone->due_on).' |',
            '| Ngày xuất | '.now((string) config('app.local_timezone'))->format('d-m-Y H:i').' |',
            '| Nguồn dữ liệu | TestManagement: kết quả mới nhất của từng test case trong mốc · bug đang mở · ma trận truy vết |',
            '', '---', '', '## 1. Khuyến nghị', '',
            '> ## '.(self::VERDICT[$r['recommendation']] ?? $r['recommendation']), '>',
            '> Đạt '.count(array_filter($r['criteria'], fn ($c) => $c['status'] === 'met')).'/'.count($r['criteria']).' tiêu chí exit.',
        ];

        if ($milestone->decision !== null) {
            $L[] = '>';
            $L[] = '> Quyết định của PM: **'.(self::VERDICT[$milestone->decision] ?? $milestone->decision).'**'.($milestone->decided_at ? ' ngày '.$milestone->decided_at->copy()->setTimezone((string) config('app.local_timezone'))->format('d-m-Y') : '')
                .($milestone->decision_note ? ' - '.$cell($milestone->decision_note) : '');
        }

        $L = [...$L, '', '> ⚠️ Quyết định release thuộc về PM/PO. Báo cáo này cung cấp căn cứ, không thay thế quyết định đó.', '', '---', '',
            '## 2. Vùng CHƯA được kiểm thử', ''];
        $gaps = array_filter($r['units'], fn (array $u) => $u['state'] !== 'run');
        $L = [...$L, ...($gaps === [] ? ['Mọi module × nền tảng trong phạm vi đều đã có lần chạy.'] : [
            '| Module | Nền tảng | Trạng thái |', '|---|---|---|',
            ...array_map(fn (array $u) => '| '.$cell($u['module']['name'] ?? '-').' | '.(self::PLATFORM[$u['platform']] ?? $u['platform']).' | '
                .($u['state'] === 'no_cases' ? 'Chưa có test case' : 'Chưa chạy').' |', $gaps),
        ])];
        $skipped = (int) $r['total']['skipped'];
        $L = [...$L, ...($skipped > 0 ? ['', "**Nợ kiểm thử (TC bị SKIPPED):** {$skipped} TC."] : []), '', '---', '', '## 3. Đối chiếu tiêu chí Exit', '',
            '| # | Tiêu chí | Ngưỡng | Thực tế | Kết quả |', '|---|---|---|---|---|'];

        foreach (array_values($r['criteria']) as $i => $c) {
            $unit = $c['unit'] === 'percent' ? '%' : '';
            $sign = $c['kind'] === 'max' ? '≤ ' : ($c['kind'] === 'min' ? '≥ ' : '');
            // tiêu chí mặc định không lưu chữ: lấy câu tiếng Việt như mọi tài liệu của repo skills
            $text = $c['text'] ?? __("plans.criterion.{$c['id']}", [], 'vi');
            $waiver = is_array($c['waiver']) ? trim(($c['waiver']['note'] ?? '').(isset($c['waiver']['by']) ? " ({$c['waiver']['by']})" : '')) : null;
            $L[] = '| '.($i + 1).' | '.$cell($text).' | '.($c['kind'] === 'manual' ? '-' : $sign.self::number((float) $c['threshold']).$unit).' | '
                .($c['actual'] === null ? '-' : self::number((float) $c['actual']).$unit).' | '.(self::STATUS[$c['status']] ?? $c['status'])
                .($waiver ? ' - '.$cell($waiver) : '').' |';
        }

        $t = $r['total'];
        $L = [...$L, '', '---', '', '## 4. Kết quả kiểm thử theo module', '',
            '| Module | Nền tảng | Tổng TC | ✅ PASS | ❌ FAIL | ⚠️ BLOCKED | ⏭️ SKIP | Chưa chạy | Pass rate |', '|---|---|---|---|---|---|---|---|---|',
            ...array_map(fn (array $u) => '| '.$cell($u['module']['name'] ?? '-').' | '.(self::PLATFORM[$u['platform']] ?? $u['platform']).' | '
                .implode(' | ', array_map(fn ($k) => $u['counts'][$k], ['total', 'pass', 'fail', 'blocked', 'skipped', 'untested'])).' | '.$rate($u['rate']).' |', $r['units']),
            '| **Tổng** | | **'.$t['total'].'** | **'.$t['pass'].'** | **'.$t['fail'].'** | **'.$t['blocked'].'** | **'.$t['skipped'].'** | **'.$t['untested'].'** | **'.$rate($r['rate']).'** |',
            '', '> Pass rate = PASS / (PASS + FAIL + BLOCKED). SKIPPED không tính vào mẫu số nhưng vẫn là nợ kiểm thử ở mục 2.'];

        $a = $r['automation'];

        if (($a['automated'] ?? 0) > 0) {
            $L[] = '';
            $L[] = "**Automation** (báo riêng, không cộng vào bảng trên): {$a['automated']}/{$a['total']} TC đã automate · lần chạy gần nhất {$a['pass']} PASS · {$a['fail']} FAIL · {$a['flaky']} không ổn định.";
        }

        if (($r['checklists'] ?? []) !== []) {
            $L = [...$L, '', '### 4b. Kết quả rà checklist (báo riêng, không cộng vào bảng trên)', '',
                '| Checklist | Loại | Nền tảng | ✅ PASS | ❌ FAIL | ⚠️ BLOCKED | ⏭️ SKIP |', '|---|---|---|---|---|---|---|'];

            foreach ($r['checklists'] as $c) {
                $n = $c['counts'] ?? [];
                $L[] = '| '.$cell($c['code'].' · '.$c['title']).' | '.$cell($c['type']).' | '.(self::PLATFORM[$c['platform']] ?? $c['platform']).' | '
                    .implode(' | ', array_map(fn ($k) => $n[$k] ?? 0, ['pass', 'fail', 'blocked', 'skipped'])).' |';
            }
        }

        $b = $r['bugs'];
        $L = [...$L, '', '---', '', '## 5. Tình hình lỗi', '', '| Severity | Đang mở |', '|---|---|',
            ...array_map(fn ($k, $label) => "| {$label} | ".($b['severity'][$k] ?? 0).' |', array_keys(self::SEVERITY), self::SEVERITY),
            ...($b['unrated'] > 0 ? ['| Chưa chấm | '.$b['unrated'].' |'] : [])];

        if ($b['items'] !== []) {
            $L = [...$L, '', '**Bug đang mở, xếp theo mức ảnh hưởng:**', '', '| Bug | Severity | Module | Tóm tắt | Test case |', '|---|---|---|---|---|',
                ...array_map(fn (array $i) => '| '.$i['key'].' | '.(self::SEVERITY[$i['severity'] ?? ''] ?? '-').' | '.$cell($i['module']).' | '.$cell($i['title']).' | '.($i['tc_id'] ?? '-').' |', $b['items'])];

            if ($b['total'] > count($b['items'])) {
                $L = [...$L, '', '…và '.($b['total'] - count($b['items'])).' bug khác, xem danh sách đầy đủ trên hệ thống.'];
            }
        }

        $cov = $r['coverage'];
        $crit = $r['critical_requirements'];
        $L = [...$L, '', '---', '', '## 6. Độ phủ yêu cầu', '', '| Chỉ số | Giá trị |', '|---|---|',
            '| REQ có ít nhất 1 TC | '.$cov['covered'].'/'.$cov['total'].' = '.$rate($cov['total'] === 0 ? null : ReleaseReport::percent($cov['covered'], $cov['total'])).' |',
            '| REQ Critical có TC PASS | '.$crit['passed'].'/'.$crit['total'].' |'];

        if ($cov['missing'] !== []) {
            $L[] = '';
            // missing chỉ giữ 50 mã đầu: số lượng phải lấy từ tổng
            $none = $cov['total'] - $cov['covered'];
            $L[] = "**{$none} REQ chưa có TC:** ".implode(', ', $cov['missing']).($none > count($cov['missing']) ? ', …' : '').'.';
        }

        if ($r['criteria_changed_late'] ?? false) {
            $L = [...$L, '', '> ⚠️ Tiêu chí exit đã sửa sau khi mốc bắt đầu: người đọc cần biết khi so với các mốc trước.'];
        }

        return implode("\n", $L)."\n";
    }

    private static function number(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    }
}
