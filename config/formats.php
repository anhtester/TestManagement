<?php

/**
 * Bảng của repo skills mà bộ nhập nhận ra (docs/PLAN.md mục 2.2). Repo skills đổi tên cột hay thêm giá trị thì thêm tên
 * mới vào đây, không phải sửa mã. Tên cột so không phân biệt hoa thường.
 *
 * - match: có đủ cột ở all và ít nhất min cột ở any thì là bảng loại này.
 * - core: thiếu một cột là không nhập bảng. Cột khác thiếu thì vẫn nhập, giữ giá trị đang có và nhắc.
 * - optional: thiếu là chuyện thường, không nhắc.
 * - columns: tên chuẩn (dùng khi xuất) => các tên khác cùng nghĩa.
 * Cột không có ở đây: test case, requirement giữ lại nguyên văn ở "cột thêm"; bảng khác thì bỏ qua.
 */
return [
    // Bản định dạng repo skills khai ở scripts/test-management/format.json. Bản cao hơn vẫn nhập được, chỉ nhắc cập nhật.
    'version' => 1,

    // nhánh của docs/ chỉ chứa tài liệu đọc: cất nguyên văn vào kho Tài liệu, không tìm bảng dữ liệu trong đó. File ở nhánh khác
    // mà không có bảng nào nhận ra được cũng vào kho.
    'document_folders' => ['documents', 'test-plans', 'user-guides', 'design-reviews', 'quality-insights', 'traceability'],

    // số cột thêm giữ lại tối đa cho mỗi bảng
    'max_extra' => 20,

    'tables' => [
        'test_case' => [
            'match' => ['all' => ['TC ID'], 'any' => ['Test Scenario', 'Test Steps', 'Expected Result'], 'min' => 2],
            'core' => ['TC ID', 'Test Scenario', 'Test Steps', 'Expected Result'],
            'columns' => [
                'TC ID' => ['Test Case ID', 'TC_ID', 'ID', 'Case ID', 'Test ID', 'Mã TC', 'Mã test case'],
                'REQ ID' => ['Requirement ID', 'REQ_ID', 'Mã REQ', 'REQ IDs'],
                'Module' => [],
                'Risk Level' => ['Risk', 'Mức rủi ro'],
                'Test Scenario' => ['Test Title', 'Title', 'Scenario', 'Test Name', 'Test Case Name', 'Test Case', 'Test Case Description', 'Test Description', 'Name', 'Kịch bản', 'Kịch bản test', 'Tiêu đề', 'Tên test case'],
                'Pre-Condition' => ['Pre-Conditions', 'Precondition', 'Preconditions', 'Điều kiện trước', 'Tiền điều kiện'],
                'Test Steps' => ['Steps', 'Step', 'Steps to Reproduce', 'Các bước', 'Các bước thực hiện', 'Bước thực hiện'],
                'Test Data' => ['Data', 'Dữ liệu test', 'Dữ liệu kiểm thử'],
                'Expected Result' => ['Expected Results', 'Expected', 'Expected Outcome', 'Kết quả mong đợi', 'Kết quả kỳ vọng'],
                'Priority' => ['Độ ưu tiên', 'Mức ưu tiên'],
                'Automation' => ['Automatable', 'Automated', 'Tự động hoá'],
                'Auto Type' => ['Automation Type', 'Loại automation'],
                'Tags' => ['Tag', 'Nhãn'],
            ],
            // đội chỉ test tay không có hai cột này: chuyện thường, không nhắc
            'optional' => ['Automation', 'Auto Type'],
        ],
        'requirement' => [
            'match' => ['all' => ['REQ ID'], 'any' => ['Tên yêu cầu', 'Mô tả', 'Acceptance Criteria'], 'min' => 2],
            'core' => ['REQ ID', 'Tên yêu cầu'],
            'columns' => [
                'REQ ID' => ['Requirement ID', 'REQ_ID', 'Mã REQ', 'Mã yêu cầu'],
                'Tên yêu cầu' => ['Requirement', 'Requirement Name', 'Title', 'Tiêu đề'],
                'Nền tảng' => ['Platform', 'Platforms'],
                'Mô tả' => ['Description', 'Mô tả chi tiết'],
                'Acceptance Criteria' => ['AC', 'Tiêu chí chấp nhận'],
                'Trạng thái' => ['Status'],
                'Cập nhật lần cuối' => ['Last Updated', 'Cập nhật'],
                'Nguồn' => ['Source'],
            ],
            // không có cột này là chuyện thường: nền tảng đã nằm ở tên file
            'optional' => ['Nền tảng'],
        ],
        'story' => [
            'match' => ['all' => ['Story ID', 'Tên Story'], 'any' => [], 'min' => 0],
            'core' => ['Story ID', 'Tên Story'],
            'columns' => [
                'Story ID' => ['Mã Story', 'User Story ID'],
                'Tên Story' => ['Story', 'Story Name', 'Tên User Story'],
                'REQ bao phủ' => ['REQ', 'Requirements', 'REQ IDs'],
            ],
            'optional' => ['REQ bao phủ'],
        ],
        'ambiguity' => [
            'match' => ['all' => ['Câu hỏi'], 'any' => ['Assumption tạm', 'Nguy cơ'], 'min' => 1],
            'core' => ['Mã', 'Câu hỏi'],
            'columns' => [
                'Mã' => ['AMB ID', 'ID', 'Code'],
                'Câu hỏi' => ['Question', 'Điểm chưa rõ'],
                'Nguy cơ' => ['Impact', 'Ảnh hưởng'],
                'Mức độ' => ['Level', 'Mức'],
                'Assumption tạm' => ['Assumption', 'Giả định tạm', 'Giả định'],
                'Trạng thái' => ['Status'],
                'Kết luận' => ['Conclusion', 'Câu trả lời'],
            ],
            // Trạng thái, Kết luận chỉ có ở file index của module; bảng Assumptions trong file test case chỉ có mã, câu hỏi, giả định
            'optional' => ['Nguy cơ', 'Mức độ', 'Trạng thái', 'Kết luận'],
        ],
        'risk' => [
            'match' => ['all' => ['Mã', 'Rủi ro'], 'any' => ['Mô tả', 'Mitigation'], 'min' => 1],
            'core' => ['Mã', 'Rủi ro'],
            'columns' => [
                'Mã' => ['RISK ID', 'ID', 'Code'],
                'Rủi ro' => ['Risk'],
                'Mô tả' => ['Description'],
                'Mitigation' => ['Giảm thiểu', 'Cách giảm thiểu', 'Biện pháp'],
            ],
        ],
        'change' => [
            'match' => ['all' => ['Ngày', 'Tóm tắt thay đổi'], 'any' => [], 'min' => 0],
            'core' => ['Ngày', 'Tóm tắt thay đổi'],
            'columns' => [
                'Ngày' => ['Date'],
                'Nguồn' => ['Source'],
                'REQ ảnh hưởng' => ['Affected REQ', 'REQ bị ảnh hưởng'],
                'Loại' => ['Type'],
                'Tóm tắt thay đổi' => ['Summary', 'Tóm tắt'],
                'TC cần xử lý' => ['Affected TC', 'TC bị ảnh hưởng', 'TC ảnh hưởng'],
            ],
            // nhật ký trong file test case chỉ nói TC, trong file requirement chỉ nói REQ
            'optional' => ['REQ ảnh hưởng', 'TC cần xử lý'],
        ],
    ],

    /*
     * Chữ khác của giá trị, viết thường => giá trị hệ thống. Chỉ khai chữ rõ nghĩa: P1, P2 mỗi nơi hiểu một kiểu nên
     * không có sẵn. Chữ không nhận ra thì dòng vẫn nhập, trường đó giữ như cũ và dòng có nhắc nhở.
     */
    'values' => [
        'Priority' => ['highest' => 'critical', 'nghiêm trọng' => 'critical', 'cao' => 'high', 'trung bình' => 'medium', 'normal' => 'medium', 'thấp' => 'low', 'lowest' => 'low'],
        'Risk Level' => ['nghiêm trọng' => 'critical', 'cao' => 'high', 'trung bình' => 'medium', 'thấp' => 'low'],
        'Automation' => ['có' => 'yes', 'y' => 'yes', 'automated' => 'yes', 'một phần' => 'partial', 'không' => 'no', 'n' => 'no', 'manual' => 'no'],
        'Mức độ' => ['cao' => 'high', 'trung bình' => 'medium', 'thấp' => 'low'],
    ],
];
