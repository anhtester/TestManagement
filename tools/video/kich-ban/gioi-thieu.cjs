/*
  Video giới thiệu cả hệ thống. Lời đọc và nội dung người dùng đã duyệt 29-12-2026: chỉ sửa khi được yêu cầu.
  Cảnh vsrun tới aibug là một lần AI chạy test thật (runner và tài khoản Claude của máy, khoảng 2 phút, gần 90.000 token).
  Quay lại từ cảnh vspush tới vspull thì "up --moi" trước, vì các cảnh đó đã đổi dữ liệu của bản sao.
*/
const CRM = '/projects/CRM';
const BOOK = '/projects/BK';
const LOGIN_FILE = 'docs/testcases/login/web/test_cases_login_web.md';
/** Lần giao việc AI mới nhất trong bản sao */
const job = (h) =>
  h.php(
    "$j = App\\Models\\AgentJob::latest('id')->first(); echo json_encode(['status' => $j?->status, 'job' => $j?->number, 'run' => App\\Models\\TestRun::find($j?->test_run_id)?->number]);",
  );

module.exports = {
  title: 'TestManagement',
  type: 'gioi-thieu',
  intro: {
    sub: 'Quản lý kiểm thử, làm việc với AI liên tục',
    say: 'Xin chào! Đây là TestManagement, hệ thống quản lý kiểm thử được xây dựng để làm việc với AI liên tục, từ yêu cầu, test case, chạy test cho đến báo cáo.',
  },
  outro: {
    sub: 'Bạn giao việc, AI làm cùng bạn liên tục',
    say: 'Với TestManagement, bạn giao việc, AI làm cùng bạn liên tục, và mọi kết quả nằm gọn một chỗ. Hệ thống cài được trên máy của bạn, bằng Docker, hoặc trên hosting. Cảm ơn bạn đã theo dõi!',
  },
  scenes: [
    {
      id: 'login',
      chapter: 'Bắt đầu',
      title: 'Đăng nhập',
      sub: 'Bằng email và mật khẩu, passkey, hoặc tài khoản Google, GitHub khi Admin bật',
      say: 'Bạn đăng nhập bằng email và mật khẩu, bằng passkey, hoặc bằng tài khoản Google, GitHub nếu Admin đã bật.',
      guest: true,
      url: '/login',
      run: async (h) => {
        await h.click('#email', 150);
        await h.type('#email', h.admin.email);
        await h.click('#password', 150);
        await h.type('#password', h.admin.password);
        await h.click('[data-test=login-button]', 300);
        await h.page.waitForURL('**/dashboard');
        await h.sleep(1300);
      },
    },
    {
      id: 'dash',
      chapter: 'Bắt đầu',
      title: 'Tổng quan',
      sub: 'Tình hình kiểm thử của mọi dự án trên một màn hình',
      say: 'Trang Tổng quan cho thấy tình hình kiểm thử của mọi dự án: tỉ lệ Pass, bug đang mở, việc cần chú ý, lịch và các mốc release sắp tới.',
      url: '/dashboard',
      run: async (h) => {
        await h.move(420, 200, 700);
        await h.move(1250, 200, 1100);
        await h.scroll(900, 2400);
        await h.sleep(300);
        await h.scroll(900, 2400);
      },
    },
    {
      id: 'proj',
      chapter: 'Bắt đầu',
      title: 'Dự án',
      sub: 'Mỗi hệ thống cần test là một dự án, có module, thành viên và số liệu riêng',
      say: 'Mỗi hệ thống cần test là một dự án riêng. Mở dự án ra, bạn thấy ngay tiến độ từng module và các lần chạy gần đây.',
      url: '/projects',
      run: async (h) => {
        await h.click('text=Perfex CRM', 1700);
        await h.move(620, 420, 700);
        await h.sleep(300);
        await h.move(1250, 470, 900);
        await h.scroll(230, 1300);
        await h.sleep(500);
      },
    },
    {
      id: 'chat',
      chapter: 'Làm việc với AI',
      title: 'Giao việc cho AI ngay trên web',
      sub: 'Chọn mẫu có sẵn hoặc tự gõ yêu cầu, Claude nhận việc và làm',
      say: 'Điểm chính của hệ thống là bạn giao việc cho AI ngay trên web. Mở Chat AI, chọn mẫu có sẵn hoặc tự gõ yêu cầu, ví dụ nhờ Claude viết test case cho một module.',
      url: `${BOOK}/chat`,
      run: async (h) => {
        await h.move(900, 500, 600);
        await h.click(h.text('Viết test case'), 900);
        await h.page.keyboard.type('auth', { delay: 130 });
        await h.sleep(900);
        const b = h.page.getByRole('button', { name: 'Gửi' }).filter({ visible: true }).last();
        await h.to(b, 900);
        await h.sleep(1500);
      },
    },
    {
      id: 'chat2',
      chapter: 'Làm việc với AI',
      title: 'Trao đổi liên tục trong hội thoại',
      sub: 'Đọc câu trả lời, giao tiếp việc mới mà không rời hệ thống',
      say: 'Claude làm xong thì trả lời ngay trong hội thoại. Bạn đọc kết quả rồi giao tiếp việc mới, cứ thế làm việc với AI liên tục.',
      url: async (h) => `${BOOK}/chat/${await h.php("echo App\\Models\\AiChat::whereHas('project', fn ($q) => $q->where('code', 'BK'))->latest('id')->value('id');")}`,
      before: async (h) => {
        await h.sleep(1800);
        await h.move(1000, 480, 200);
        await h.scroll(-160, 300);
      },
      run: async (h) => {
        await h.move(1080, 520, 700);
        await h.sleep(1300);
        await h.scroll(300, 1800);
        await h.sleep(1700);
      },
    },
    {
      id: 'vsrun',
      chapter: 'Làm việc với AI',
      title: 'Bật runner trên máy của bạn',
      sub: 'Mở repo skills, chạy runner trong terminal, máy sẵn sàng nhận việc',
      say: 'AI cũng chạy test thay bạn. Trên máy của bạn, mở repo skills rồi bật runner. Chương trình nhỏ này đứng chờ và nhận việc được giao từ web.',
      runner: 'prepare',
      terminal: { open: 'scripts/test-management/README.md:1', commands: [{ cmd: 'node scripts/test-management/tm-runner.mjs', ms: 6500 }] },
    },
    {
      id: 'aijob',
      chapter: 'Làm việc với AI',
      title: 'Giao test case cho AI chạy',
      sub: 'Chọn máy, chọn agent rồi bấm Chạy bằng AI',
      say: 'Ở test case cần chạy, bấm Chạy bằng AI, chọn máy và agent. Hệ thống tạo lần chạy mới và giao việc cho Claude ngay.',
      runner: 'start',
      url: `${CRM}/test-cases?open=CRM_LOGIN_TC_001`,
      run: async (h) => {
        await h.sleep(300);
        await h.click(h.text('Chạy bằng AI'), 1300);
        await h.move(760, 335, 600);
        await h.sleep(500);
        await h.move(1080, 335, 600);
        await h.sleep(500);
        await h.click(h.page.locator('[data-test=submit-job]').first(), 600);
        await h.page.waitForURL(/\/job\/|\/run\//, { timeout: 8000 }).catch(() => {});
        await h.sleep(2500);
      },
    },
    {
      id: 'jobdone',
      chapter: 'Làm việc với AI',
      title: 'Theo dõi AI làm việc',
      sub: 'Lời kết, nhật ký từng bước và số token đã dùng',
      say: 'Claude mở trình duyệt, làm từng bước rồi viết lời kết. Bạn xem được toàn bộ nhật ký, biết AI đã làm gì và dùng hết bao nhiêu token.',
      url: async (h) => {
        for (let i = 0; i < 200; i++) {
          const { status, job: number } = JSON.parse(await job(h));
          if (['done', 'failed', 'cancelled'].includes(status)) return `${CRM}/job/CRM-J${number}`;
          await h.sleep(3000);
        }
        throw new Error('AI chạy quá 10 phút chưa xong');
      },
      run: async (h) => {
        await h.move(700, 300, 700);
        await h.sleep(900);
        await h.move(900, 560, 500);
        await h.scroll(520, 2200);
        await h.sleep(1500);
        await h.scroll(600, 2200);
        await h.sleep(1000);
      },
    },
    {
      id: 'runres',
      chapter: 'Làm việc với AI',
      title: 'AI ghi kết quả về ngay',
      sub: 'Chấm Pass, Fail cho từng test case, kèm ảnh và video',
      say: 'Kết quả tự về đúng lần chạy. Ở đây Claude chấm Fail ở bước ba, kèm ảnh chụp và video làm bằng chứng.',
      runner: 'stop',
      url: async (h) => `${CRM}/run/CRM-R${JSON.parse(await job(h)).run}?open=CRM_LOGIN_TC_001`,
      run: async (h) => {
        await h.move(560, 495, 800);
        await h.sleep(1100);
        await h.move(1050, 560, 500);
        const e = h.page
          .getByText(/^Evidence \(/)
          .filter({ visible: true })
          .first();
        const b = await e.boundingBox();
        await h.scroll((b ? b.y : 1500) - 260, 3000);
        await h.sleep(2200);
      },
    },
    {
      id: 'aibug',
      chapter: 'Làm việc với AI',
      title: 'AI tự mở bug khi thấy lỗi',
      sub: 'Đủ bước tái hiện, mong đợi, thực tế, chờ người xác nhận',
      say: 'Claude còn tự mở bug, ghi đủ các bước tái hiện, mong đợi và thực tế. Bạn chỉ việc xem lại rồi xác nhận.',
      url: async (h) => `${CRM}/run/CRM-R${JSON.parse(await job(h)).run}`,
      run: async (h) => {
        await h.click(
          h.page
            .getByText(/^CRM-\d+$/)
            .filter({ visible: true })
            .last(),
          1600,
        );
        await h.move(800, 480, 600);
        await h.sleep(800);
        await h.scroll(420, 2000);
        await h.sleep(900);
      },
    },
    {
      id: 'mcp',
      chapter: 'Làm việc với AI',
      title: 'Nối AI agent qua MCP',
      sub: 'Claude Code, Codex, Antigravity đọc và ghi thẳng vào dự án',
      say: 'Claude Code, Codex hay Antigravity trên máy bạn cũng nối thẳng vào hệ thống qua MCP. AI tự tìm, đọc và ghi requirement, test case, kết quả chạy và bug.',
      url: `${CRM}/tokens`,
      run: async (h) => {
        await h.move(700, 560, 600);
        await h.scroll(300, 1200);
        await h.click(h.text('Codex'), 1000);
        await h.click(h.text('Antigravity'), 1000);
        await h.click(h.page.getByText('Claude Code', { exact: true }).filter({ visible: true }).last(), 700);
      },
    },
    {
      id: 'vspush',
      chapter: 'Đồng bộ repo skills',
      title: 'tm sync push',
      sub: 'Đối chiếu trước bằng --dry-run, rồi đẩy tài liệu từ repo lên',
      say: 'Tài liệu trong repo skills được đồng bộ bằng lệnh tm. Mở terminal, chạy tm sync push kèm tuỳ chọn dry run để đối chiếu trước, xem mục nào mới, mục nào thay đổi. Đúng ý rồi thì đẩy lên thật.',
      before: ({ dir, fs, join }) => {
        const file = join(dir, LOGIN_FILE);
        const text = fs.readFileSync(file, 'utf8');
        const edited = text.replace(/^(\| CRM_LOGIN_TC_003 .*?), không đăng nhập bên thứ ba/m, '$1, không có nút đăng nhập bên thứ ba');
        if (edited === text) throw new Error('CRM_LOGIN_TC_003 không còn câu để sửa thử');
        fs.writeFileSync(file, edited);
      },
      terminal: {
        open: `${LOGIN_FILE}:21`,
        commands: [
          { cmd: 'tm whoami', wait: 1800 },
          { cmd: 'tm sync push docs/testcases/login/web --dry-run', wait: 2400 },
          { cmd: 'tm sync push docs/testcases/login/web', wait: 2600 },
        ],
      },
    },
    {
      id: 'synced',
      chapter: 'Đồng bộ repo skills',
      title: 'Phiên bản mới có ngay trên web',
      sub: 'Tô rõ chữ đã đổi so với bản trước',
      say: 'Trên web, test case vừa đẩy có ngay phiên bản mới. Hệ thống tô rõ chữ nào đã đổi so với bản trước.',
      url: `${CRM}/test-cases?open=CRM_LOGIN_TC_003`,
      run: async (h) => {
        await h.sleep(500);
        await h.click(
          h.page
            .getByRole('tab', { name: /Phiên bản/ })
            .or(h.page.getByRole('button', { name: /Phiên bản/ }))
            .filter({ visible: true })
            .first(),
          1500,
        );
        await h.move(1150, 560, 600);
        await h.sleep(1600);
      },
    },
    {
      id: 'webedit',
      chapter: 'Đồng bộ repo skills',
      title: 'Sửa test case trên web',
      sub: 'Lưu là có phiên bản mới, lịch sử vẫn giữ đủ',
      say: 'Chiều ngược lại cũng được. Bạn sửa test case ngay trên web rồi bấm Lưu.',
      url: `${CRM}/test-cases?open=CRM_LOGIN_TC_002`,
      run: async (h) => {
        await h.sleep(300);
        await h.click(
          h.page
            .locator('[data-test=edit-asset]')
            .or(h.page.getByRole('button', { name: 'Sửa', exact: true }))
            .filter({ visible: true })
            .first(),
          900,
        );
        const i = h.page.getByRole('dialog').locator('input:visible,textarea:visible').first();
        await h.click(i, 200);
        await h.page.keyboard.press('End');
        for (const c of ' khi vừa mở trang') {
          await h.page.keyboard.type(c);
          await h.sleep(50);
        }
        await h.sleep(500);
        await h.click(h.page.getByRole('dialog').getByRole('button', { name: 'Lưu', exact: true }), 1900);
      },
    },
    {
      id: 'vspull',
      chapter: 'Đồng bộ repo skills',
      title: 'tm sync pull',
      sub: 'Bản sửa trên web về đúng dòng trong file, AI làm tiếp trên bản mới nhất',
      say: 'Về máy, chạy tm sync pull. Bản sửa được ghi về đúng dòng trong file, để AI đọc bản mới nhất và làm tiếp. Repo và hệ thống luôn khớp nhau.',
      before: ({ dir, run }) => run('git', ['commit', '-qam', 'demo: edit login test case'], { cwd: dir }),
      terminal: {
        open: `${LOGIN_FILE}:20`,
        commands: [
          { cmd: 'tm sync pull --dry-run', wait: 2400 },
          { cmd: 'tm sync pull', wait: 2600 },
          { cmd: 'git diff --stat', wait: 2200 },
        ],
      },
    },
    {
      id: 'req',
      chapter: 'Yêu cầu',
      title: 'Requirement',
      sub: 'Mỗi yêu cầu nối với User Story và các test case kiểm chứng nó',
      say: 'Ở trang Requirement, mỗi yêu cầu được nối với User Story và các test case kiểm chứng nó, nên bạn biết ngay yêu cầu nào chưa có test case.',
      url: `${CRM}/requirements`,
      run: async (h) => {
        await h.click('text=REQ-CUST-01', 1200);
        await h.move(1250, 560, 600);
        await h.scroll(700, 2200);
      },
    },
    {
      id: 'amb',
      chapter: 'Yêu cầu',
      title: 'Điểm chưa rõ và rủi ro',
      sub: 'Lưu câu hỏi chờ PO, BA trả lời và những rủi ro cần chú ý khi test',
      say: 'Chỗ nào tài liệu chưa rõ, bạn ghi lại để PO hoặc BA trả lời. Các rủi ro cần chú ý khi test cũng được lưu ở đây.',
      url: `${CRM}/requirements/ambiguities`,
      run: async (h) => {
        await h.move(700, 560, 600);
        await h.scroll(420, 1500);
        await h.scroll(-420, 700);
        await h.click(h.link(/Rủi ro \(RISK\)/), 1500);
        await h.move(700, 560, 500);
      },
    },
    {
      id: 'cr',
      chapter: 'Yêu cầu',
      title: 'Change request',
      sub: 'Yêu cầu vừa đổi là biết ngay test case nào phải xem lại',
      say: 'Khi yêu cầu thay đổi, change request liệt kê những requirement bị sửa và các test case cần xem lại, để bạn xử lý từng việc.',
      url: `${CRM}/requirements/change-requests`,
      run: async (h) => {
        await h.click('text=Quyết định của PO trả lời 13 ambiguity', 1600);
        await h.move(900, 560, 500);
        await h.scroll(700, 2200);
      },
    },
    {
      id: 'tc',
      chapter: 'Test case',
      title: 'Test case',
      sub: 'Bước, dữ liệu, kết quả mong đợi, kèm phiên bản và lịch sử thay đổi',
      say: 'Mỗi test case có đủ điều kiện, các bước, dữ liệu và kết quả mong đợi, kèm phiên bản và lịch sử thay đổi.',
      url: `${CRM}/test-cases`,
      run: async (h) => {
        await h.click('text=CRM_CUST_TC_001', 1200);
        await h.move(1250, 560, 600);
        await h.scroll(800, 2600);
      },
    },
    {
      id: 'kanban',
      chapter: 'Công việc',
      title: 'Ticket, Kanban và Backlog',
      sub: 'Epic, Story, Task, Bug nằm chung một chỗ, không cần Jira',
      say: 'Công việc được quản lý bằng ticket, trên bảng Kanban và Backlog. Epic, Story, Task, Bug nằm chung một chỗ, không cần tới Jira.',
      url: `${CRM}/tickets`,
      run: async (h) => {
        await h.sleep(500);
        await h.move(520, 600, 600);
        await h.scroll(420, 1600);
        await h.move(900, 600, 600);
        await h.scroll(300, 1100);
        await h.move(1000, 60, 500);
        await h.scroll(-900, 600);
        await h.click(h.text('Backlog'), 1300);
        await h.move(900, 560, 500);
        await h.scroll(350, 1300);
      },
    },
    {
      id: 'bug',
      chapter: 'Công việc',
      title: 'Bug',
      sub: 'Mức độ, bước tái hiện, người phụ trách và test case liên quan',
      say: 'Mỗi bug ghi rõ mức độ, các bước tái hiện, kết quả mong đợi và thực tế, kèm người phụ trách và test case liên quan.',
      url: `${CRM}/ticket/18`,
      run: async (h) => {
        await h.move(700, 520, 600);
        await h.scroll(700, 2600);
        await h.sleep(500);
      },
    },
    {
      id: 'plan',
      chapter: 'Kế hoạch',
      title: 'Mốc release',
      sub: 'Khuyến nghị GO hay NO-GO dựa trên tiêu chí exit và kết quả test',
      say: 'Với mốc release, hệ thống so kết quả test với các tiêu chí đã đặt, rồi khuyến nghị nên phát hành hay chưa. Quyết định cuối cùng vẫn là của Project Manager.',
      url: `${CRM}/plans/release_1.0`,
      run: async (h) => {
        await h.move(800, 500, 500);
        await h.scroll(650, 2000);
        await h.sleep(700);
        await h.scroll(800, 2200);
      },
    },
    {
      id: 'suite',
      chapter: 'Kế hoạch',
      title: 'Bộ test và checklist',
      sub: 'Gom test case cho từng đợt chạy, rà nhanh trước khi phát hành',
      say: 'Bộ test gom các test case cho từng đợt chạy. Còn checklist giúp bạn rà nhanh những điểm quan trọng trước khi phát hành.',
      url: `${CRM}/plans/suites`,
      run: async (h) => {
        await h.move(800, 480, 500);
        await h.scroll(300, 1200);
        await h.scroll(-300, 600);
        await h.click(h.link('Checklist'), 1400);
        await h.click('text=Checklist Smoke', 1800);
      },
    },
    {
      id: 'runs',
      chapter: 'Thực thi',
      title: 'Chạy test',
      sub: 'Người và AI cùng ghi kết quả một nơi, có nhãn nguồn và evidence',
      say: 'Lần chạy do người hay AI tạo đều nằm chung một nơi, có nhãn ghi rõ nguồn. Mỗi test case được chấm Pass, Fail, Blocked hoặc Skipped, kèm evidence.',
      url: `${CRM}/runs`,
      run: async (h) => {
        await h.move(900, 480, 700);
        await h.sleep(500);
        await h.click('text=Release 1.0 · Regression High', 1700);
        await h.move(1000, 560, 500);
        await h.scroll(800, 2600);
      },
    },
    {
      id: 'auto',
      chapter: 'Thực thi',
      title: 'Automation',
      sub: 'Nhận kết quả JUnit, Playwright, Allure từ CI và nối về đúng test case',
      say: 'Kết quả automation từ CI được gửi thẳng về hệ thống, theo định dạng JUnit, Playwright hoặc Allure, và nối đúng vào từng test case.',
      url: `${CRM}/automation`,
      run: async (h) => {
        await h.move(700, 480, 600);
        await h.click('text=Nightly #1003', 1600);
        await h.move(900, 560, 500);
        await h.scroll(650, 2000);
      },
    },
    {
      id: 'allure',
      chapter: 'Thực thi',
      title: 'Allure report',
      sub: 'Mở report ngay trong hệ thống: tổng quan, từng suite, từng bước của test',
      say: 'Report Allure mở được ngay trong hệ thống. Bạn xem tổng quan, vào từng suite, rồi tới chi tiết từng bước của một test, mà không phải rời trang.',
      url: `${CRM}/automation/CRM-A4`,
      run: async (h) => {
        await h.move(700, 330, 500);
        await h.click('[data-test=open-report]', 1900);
        const f = h.page.frameLocator('iframe').first();
        const q = (x) => f.locator(x).filter({ visible: true }).first();
        await h.to(q('text=test cases'), 700);
        await h.sleep(900);
        await h.click(q('a[href="#suites"]'), 1000);
        await h.click(q('.node__title:has-text("crm-chrome"), .node__name:has-text("crm-chrome")'), 900);
        for (let i = 0; i < 4 && !(await q('a.node__leaf').count()); i++) {
          await h.click(
            f
              .locator('.node__title')
              .filter({ visible: true })
              .nth(3 + i),
            700,
          );
        }
        await h.click(q('a.node__leaf'), 1500);
        await h.sleep(900);
      },
    },
    {
      id: 'trace',
      chapter: 'Báo cáo',
      title: 'Truy vết',
      sub: 'Nối liền từ requirement tới test case, lần chạy và bug',
      say: 'Báo cáo truy vết nối liền từ requirement tới test case, lần chạy và bug, cho biết phần nào đã phủ và phần nào còn thiếu.',
      url: `${CRM}/reports`,
      run: async (h) => {
        await h.move(600, 440, 600);
        await h.move(1200, 440, 900);
        await h.scroll(700, 2400);
        await h.sleep(500);
      },
    },
    {
      id: 'risk',
      chapter: 'Báo cáo',
      title: 'Rủi ro và xu hướng lỗi',
      sub: 'Thấy module nào rủi ro cao và lỗi đang dồn ở đâu',
      say: 'Báo cáo rủi ro chấm điểm từng module trước khi phát hành. Xu hướng lỗi cho thấy bug đang dồn ở đâu, và test case nào cần chú ý.',
      url: `${CRM}/reports/risk`,
      run: async (h) => {
        await h.move(900, 560, 600);
        await h.scroll(300, 1200);
        await h.sleep(500);
        await h.scroll(-300, 500);
        await h.click(h.link('Xu hướng lỗi'), 1500);
        await h.move(900, 560, 500);
        await h.scroll(500, 1600);
      },
    },
    {
      id: 'imp',
      chapter: 'Dữ liệu',
      title: 'AI ghi theo lô, hoàn tác được',
      sub: 'Nhập từ AI agent, API, Markdown, Excel hoặc JSON',
      say: 'AI ghi dữ liệu vào theo từng lô, và bạn hoàn tác được cả lô. Thay đổi lớn có thể được giữ lại chờ Project Manager duyệt. Bạn cũng nhập được từ Markdown, Excel hay JSON.',
      url: `${CRM}/imports`,
      run: async (h) => {
        await h.move(800, 480, 600);
        await h.click('text=test_cases_login_web.md', 1700);
        await h.move(900, 560, 500);
        await h.scroll(400, 1500);
      },
    },
    {
      id: 'integ',
      chapter: 'Dữ liệu',
      title: 'Kết nối bên ngoài',
      sub: 'Đồng bộ ticket hai chiều với Jira, GitLab, GitHub khi bạn cần',
      say: 'Nếu nhóm đang dùng Jira, GitLab hay GitHub, ticket được đồng bộ hai chiều với issue bên đó. Không nối thì hệ thống vẫn chạy bình thường.',
      url: `${CRM}/integrations`,
      run: async (h) => {
        await h.move(480, 330, 600);
        await h.move(850, 330, 700);
        await h.move(1250, 330, 700);
        await h.scroll(400, 1500);
      },
    },
    {
      id: 'users',
      chapter: 'Quản trị',
      title: 'Người dùng và phân quyền',
      sub: 'Dùng vai trò có sẵn hoặc tự tạo, chọn từng quyền một',
      say: 'Admin quản lý người dùng, vai trò, và bật tắt từng quyền cho Project Manager, QA, Developer hay BA.',
      url: '/admin/users',
      run: async (h) => {
        await h.move(800, 430, 600);
        await h.sleep(600);
        await h.click('text=Vai trò và quyền', 1400);
        await h.click(h.page.getByText('QA (Tester)').filter({ visible: true }).first(), 1000);
        await h.move(1000, 520, 500);
        await h.scroll(500, 1700);
      },
    },
    {
      id: 'audit',
      chapter: 'Quản trị',
      title: 'Nhật ký hoạt động',
      sub: 'Người hay AI làm gì, vào lúc nào, từ thiết bị nào đều được ghi lại',
      say: 'Mọi thao tác, của người lẫn AI, đều được ghi vào nhật ký: ai làm, lúc nào, từ thiết bị nào.',
      url: '/admin/audit',
      before: async (h) => {
        await h.click(
          h.page
            .getByText(/^Ticket/)
            .filter({ visible: true })
            .first(),
          1800,
        );
      },
      run: async (h) => {
        await h.move(900, 560, 600);
        await h.scroll(700, 2600);
        await h.sleep(400);
      },
    },
    {
      id: 'backup',
      chapter: 'Quản trị',
      title: 'Sao lưu và khôi phục',
      sub: 'Tạo, tải về và khôi phục toàn bộ cơ sở dữ liệu ngay trên web',
      say: 'Việc sao lưu và khôi phục cơ sở dữ liệu làm ngay trên web, không cần dòng lệnh.',
      url: '/admin/backups',
      run: async (h) => {
        await h.move(800, 480, 700);
        await h.sleep(500);
        await h.to('text=Khôi phục >> nth=-1', 700);
        await h.sleep(900);
      },
    },
    {
      id: 'search',
      chapter: 'Tiện ích',
      title: 'Tìm nhanh',
      sub: 'Nhấn Ctrl K, gõ vài chữ là tới đúng mục cần tìm',
      say: 'Cần tìm gì, bạn bấm Control K rồi gõ vài chữ, kết quả hiện ra ngay.',
      url: `${CRM}`,
      run: async (h) => {
        await h.click('text=Tìm nhanh', 900);
        await h.page.keyboard.type('khách hàng', { delay: 90 });
        await h.sleep(1800);
        await h.page.keyboard.press('ArrowDown');
        await h.sleep(350);
        await h.page.keyboard.press('ArrowDown');
        await h.sleep(900);
      },
    },
    {
      id: 'theme',
      chapter: 'Tiện ích',
      title: 'Giao diện theo ý bạn',
      sub: 'Sáng hoặc tối, đổi màu, cỡ chữ, tiếng Việt hoặc English',
      say: 'Giao diện tuỳ chỉnh theo ý bạn: sáng hoặc tối, màu sắc, cỡ chữ, tiếng Việt hoặc tiếng Anh.',
      url: '/settings/appearance',
      run: async (h) => {
        await h.move(900, 520, 600);
        await h.scroll(450, 1500);
        await h.sleep(300);
        await h.page.emulateMedia({ colorScheme: 'dark' });
        await h.sleep(1500);
        await h.scroll(-450, 1200);
        await h.sleep(700);
      },
    },
  ],
};
