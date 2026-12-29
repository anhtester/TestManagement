/* Hướng dẫn: đồng bộ repo skills với TestManagement bằng lệnh tm. Kịch bản mẫu cho loại video hướng dẫn. */
const CRM = '/projects/CRM';
const FILE = 'docs/testcases/login/web/test_cases_login_web.md';
const FOLDER = 'docs/testcases/login/web';
/** Lưu phần sửa của lần quay trước, để cảnh này chỉ hiện thay đổi của nó */
const commit = async ({ dir, run }) => {
  if ((await run('git', ['status', '--porcelain'], { cwd: dir })).trim()) await run('git', ['commit', '-qam', 'demo'], { cwd: dir });
};
const versions = (h) =>
  h.page
    .getByRole('tab', { name: /Phiên bản/ })
    .or(h.page.getByRole('button', { name: /Phiên bản/ }))
    .filter({ visible: true })
    .first();

module.exports = {
  title: 'Đồng bộ bằng lệnh tm',
  type: 'huong-dan',
  intro: {
    sub: 'Hướng dẫn nối repo skills với TestManagement',
    say: 'Video này hướng dẫn bạn đồng bộ repo skills với TestManagement bằng lệnh tm, từ lúc cài đặt tới khi hai bên khớp nhau.',
  },
  outro: {
    title: 'Hai bên luôn khớp nhau',
    sub: 'Sửa ở máy thì push, sửa trên web thì pull',
    say: 'Vậy là xong. Sửa ở máy thì push, sửa trên web thì pull. Trong Claude Code, bạn chỉ cần nhờ AI đồng bộ, AI sẽ tự chạy các lệnh này.',
  },
  scenes: [
    {
      id: 'cai-dat',
      title: 'Cài lệnh tm',
      sub: 'Mở repo skills, chạy npm install -g ./scripts/test-management, một lần trên mỗi máy',
      say: 'Đầu tiên, mở repo skills bằng VS Code, bật terminal rồi cài lệnh tm. Mỗi máy chỉ cần cài một lần.',
      terminal: { open: 'scripts/test-management/README.md:1', commands: [{ cmd: 'npm install -g ./scripts/test-management', wait: 2500 }] },
    },
    {
      id: 'tao-token',
      title: 'Tạo token cho dự án',
      sub: 'Dự án → tab API → Tạo token, chọn quyền Đọc và ghi',
      say: 'Tiếp theo, mở dự án trên web, vào tab API và bấm Tạo token. Đặt tên cho dễ nhớ, chọn quyền Đọc và ghi, rồi bấm Tạo. Token chỉ hiện một lần, nên bạn sao chép ngay.',
      url: CRM,
      run: async (h) => {
        await h.step(h.link('API'), 'Mở tab API', 1300);
        await h.step('[data-test=create-token]', 'Bấm Tạo token', 900);
        const dialog = h.page.getByRole('dialog');
        await h.click(dialog.locator('input:visible').first(), 200);
        await h.type(dialog.locator('input:visible').first(), 'Máy của tester');
        await h.step(dialog.getByText('Đọc và ghi', { exact: true }), 'Chọn quyền Đọc và ghi', 500);
        await h.page.addStyleTag({ content: '[data-test=new-token], [role=dialog] code, [role=dialog] pre { filter: blur(7px); }' }); // không để lộ token
        await h.step(dialog.getByRole('button', { name: 'Tạo token', exact: true }), 'Bấm Tạo token', 1500);
        await h.mark(dialog.locator('[data-test=new-token]:visible').first(), 'Sao chép token, chỉ hiện một lần', 2000);
        await h.unmark();
      },
    },
    {
      id: 'kiem-tra',
      title: 'Khai token và kiểm tra',
      sub: 'Ghi TM_URL và TM_TOKEN vào file .env ở gốc repo, rồi chạy tm whoami',
      say: 'Ghi địa chỉ hệ thống và token vào file chấm env ở gốc repo. File này không được đưa lên git. Sau đó chạy tm whoami. Thấy đúng tên dự án là đã nối thành công.',
      terminal: { open: '.gitignore:1', commands: [{ cmd: 'tm whoami', wait: 3500 }] },
    },
    {
      id: 'xem-truoc',
      title: 'Xem trước khi đẩy',
      sub: 'tm sync push --dry-run: liệt kê mục mới, mục đổi, chưa ghi gì',
      say: 'Khi bạn hoặc AI vừa sửa test case trong repo, chạy tm sync push kèm tuỳ chọn dry run. Lệnh này chỉ đối chiếu: mục nào mới, mục nào thay đổi, chứ chưa ghi gì lên hệ thống.',
      before: async (repo) => {
        await commit(repo);
        const file = repo.join(repo.dir, FILE);
        const text = repo.fs.readFileSync(file, 'utf8');
        const edited = text.replace(/^(\| CRM_LOGIN_TC_004 .*?)Bấm logo trên trang đăng nhập/m, '$1Bấm logo ANHTESTER trên trang đăng nhập');
        if (edited === text) throw new Error('CRM_LOGIN_TC_004 không còn câu để sửa thử: chạy "up --moi"');
        repo.fs.writeFileSync(file, edited);
      },
      terminal: {
        open: `${FILE}:22`,
        commands: [
          { cmd: 'git diff --stat', wait: 1500 },
          { cmd: `tm sync push ${FOLDER} --dry-run`, wait: 3500 },
        ],
      },
    },
    {
      id: 'day-len',
      title: 'Đẩy lên hệ thống',
      sub: 'tm sync push: cập nhật theo mã test case, giữ đủ lịch sử',
      say: 'Đúng ý rồi thì chạy lại, bỏ dry run. Hệ thống cập nhật theo mã test case và giữ đủ lịch sử, nên chạy lại nhiều lần cũng không sinh bản trùng.',
      terminal: { open: `${FILE}:22`, commands: [{ cmd: `tm sync push ${FOLDER}`, wait: 3500 }] },
    },
    {
      id: 'xem-tren-web',
      title: 'Xem thay đổi trên web',
      sub: 'Mở test case, tab Phiên bản, chữ vừa đổi được tô rõ',
      say: 'Mở test case đó trên web, vào tab Phiên bản. Bạn thấy ngay chữ nào vừa đổi, đổi lúc nào và từ đâu.',
      url: `${CRM}/test-cases?open=CRM_LOGIN_TC_004`,
      run: async (h) => {
        await h.step(versions(h), 'Mở tab Phiên bản', 1500);
        await h.move(1150, 520, 600);
        await h.sleep(2000);
      },
    },
    {
      id: 'sua-tren-web',
      title: 'Sửa ngay trên web',
      sub: 'Bấm Sửa, đổi nội dung rồi Lưu',
      say: 'Ngược lại, khi cần sửa nhanh trên web, bạn bấm Sửa, đổi nội dung rồi bấm Lưu.',
      url: `${CRM}/test-cases?open=CRM_LOGIN_TC_001`,
      run: async (h) => {
        await h.step(
          h.page
            .locator('[data-test=edit-asset]')
            .or(h.page.getByRole('button', { name: 'Sửa', exact: true }))
            .filter({ visible: true })
            .first(),
          'Bấm Sửa',
          900,
        );
        const dialog = h.page.getByRole('dialog');
        await h.click(dialog.locator('input:visible, textarea:visible').first(), 200);
        await h.page.keyboard.press('End');
        await h.page.keyboard.type(' đầy đủ', { delay: 70 });
        await h.sleep(500);
        await h.step(dialog.getByRole('button', { name: 'Lưu', exact: true }), 'Bấm Lưu', 1900);
      },
    },
    {
      id: 'keo-ve',
      title: 'Kéo bản sửa về máy',
      sub: 'tm sync pull: chỉ đổi đúng dòng đã sửa trong file',
      say: 'Về máy, chạy tm sync pull. Lệnh chỉ ghi lại đúng dòng vừa sửa trên web, phần còn lại của file giữ nguyên. Nếu hai bên cùng sửa một dòng, lệnh sẽ báo xung đột để bạn quyết định.',
      before: commit,
      terminal: {
        open: `${FILE}:19`,
        commands: [
          { cmd: 'tm sync pull --dry-run', wait: 2600 },
          { cmd: 'tm sync pull', wait: 2600 },
          { cmd: 'git diff --stat', wait: 3000 },
        ],
      },
    },
  ],
};
