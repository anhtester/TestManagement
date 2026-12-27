/*
  TestManagement UI Kit - hành vi của component (không dùng control của hệ điều hành).
  Nạp cuối <body>, sau theme.js. Giai đoạn 1 mỗi phần ở đây thay bằng component React:
  dropdown → Select / Combobox (shadcn), chọn ngày → Calendar + Popover, menu → DropdownMenu, hộp thoại → Dialog.

  - select[data-tm-select]     dropdown theo kit; từ 8 lựa chọn (hoặc data-search="true") có ô tìm
  - input[data-tm-date]        chọn ngày; value dạng yyyy-mm-dd, hiển thị theo ngôn ngữ
                               data-days="30,90,365": nút chọn nhanh, chỉ chọn được từ ngày mai tới số cuối, không có nút Xoá
  - .password                  nút mắt hiện / ẩn mật khẩu
  - label.file                 chọn file: bấm hoặc kéo thả, kiểm accept + data-max-mb
  - [data-tm-menu]             nút mở menu thao tác (aria-controls = id menu)
  - [data-tm-toggle]           nút thu / mở một khung (aria-controls = id khung): Bộ lọc, Tuỳ chỉnh cột
  - [data-tm-open="id"]        mở <dialog id>; [data-tm-close] đóng
  - textarea[data-autosize]    ô nhiều dòng tự giãn theo nội dung (tên test case dài, không cắt chữ)
  - [data-i18n="khoá"]         chữ giao diện theo ngôn ngữ; data-i18n-ph cho placeholder, data-i18n-label cho aria-label
*/
(function () {
  'use strict';
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var uid = 0;
  var nextId = function (p) { return p + '-' + (++uid); };
  var lang = function () { return document.documentElement.lang === 'en' ? 'en' : 'vi'; };
  var CHEV = '<svg class="i i-sm dropdown__chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
  var CAL = '<svg class="i dropdown__chev" viewBox="0 0 24 24" aria-hidden="true" style="transform:none"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>';

  /* ================= Song ngữ ================= */
  var DICT = {
    vi: {
      'nav.overview': 'Tổng quan', 'nav.testing': 'Kiểm thử', 'nav.requirements': 'Requirements', 'nav.testcases': 'Test case',
      'nav.plans': 'Kế hoạch', 'nav.runs': 'Lần chạy', 'nav.bugs': 'Bug', 'nav.automation': 'Tự động hoá', 'nav.runners': 'Runner',
      'nav.trace': 'Truy vết', 'nav.system': 'Hệ thống', 'nav.uikit': 'UI Kit', 'nav.appearance': 'Cài đặt giao diện',
      'role.lead': 'Test Lead', 'top.search': 'Tìm TC, REQ, bug…', 'top.system': 'Hệ thống',
      'set.theme': 'Giao diện', 'set.light': 'Sáng', 'set.dark': 'Tối', 'set.system': 'Theo hệ thống', 'set.primary': 'Màu nút chính', 'set.accent': 'Màu đang chọn',
      'set.sidebar': 'Màu sidebar', 'set.custom': 'Tự chọn', 'set.apply': 'Áp dụng', 'set.density': 'Mật độ', 'set.textsize': 'Cỡ chữ', 'set.weight': 'Độ đậm chữ', 'set.weight.default': 'Đậm', 'set.weight.medium': 'Vừa', 'set.weight.light': 'Nhẹ',
      'set.compact': 'Gọn', 'set.default': 'Vừa', 'set.comfortable': 'Thoáng', 'set.lang': 'Ngôn ngữ',
      'btn.newRun': 'Tạo lần chạy', 'btn.aiRun': 'Giao AI chạy', 'btn.sync': 'Đồng bộ từ repo', 'btn.details': 'Xem chi tiết',
      'btn.cancel': 'Huỷ', 'btn.clearFilter': 'Xoá lọc', 'btn.preview': 'Xem trước', 'btn.revoke': 'Thu hồi token',
      'btn.approve': 'Duyệt', 'btn.export': 'Xuất Excel', 'btn.locked': 'Đang khoá', 'btn.search': 'Tìm', 'btn.edit': 'Sửa', 'btn.more': 'Khác',
      'btn.save': 'Lưu thay đổi', 'btn.saving': 'Đang lưu…', 'btn.filter': 'Lọc kết quả', 'btn.viewAll': 'Xem tất cả',
      'f.title': 'Tên test case', 'f.titleHelp': 'Câu ngắn mô tả hành vi mong đợi.', 'f.prefix': 'Prefix module',
      'f.prefixErr': 'Prefix LOGIN đã có trong project này', 'f.platform': 'Nền tảng', 'f.module': 'Module', 'f.note': 'Ghi chú khi chấm Fail',
      'f.notePh': 'Bước nào sai, thấy gì', 'f.password': 'Mật khẩu runner', 'f.date': 'Hạn chót', 'f.expires': 'Hạn dùng (có chọn nhanh)', 'f.file': 'Nhập test case từ file',
      'f.fileTitle': 'Bấm để chọn file hoặc kéo thả vào đây', 'f.fileMeta': '.md, .csv, .xlsx · tối đa 5 MB', 'f.fileBtn': 'Chọn file',
      'f.smoke': 'Chỉ test case @Smoke', 'f.deprecated': 'Hiện cả test case @Deprecated', 'f.autoQueue': 'Gửi kết quả Fail vào hàng chờ duyệt',
      'f.agent': 'Agent chạy test', 'f.searchPh': 'Tìm theo TC ID, kịch bản, tag…',
      'flt.module': 'Module', 'flt.priority': 'Ưu tiên', 'flt.result': 'Kết quả gần nhất', 'flt.from': 'Cập nhật từ', 'flt.to': 'Cập nhật đến',
      'opt.all': 'Tất cả', 'opt.allModules': 'Tất cả module', 'opt.allPriority': 'Tất cả mức ưu tiên', 'opt.allResults': 'Tất cả kết quả',
      'res.pass': 'Pass', 'res.fail': 'Fail', 'res.blocked': 'Blocked', 'res.skipped': 'Skipped', 'res.none': 'Chưa chạy',
      'st.tc': 'Test case', 'st.req': 'Requirement', 'st.passRate': 'Tỷ lệ Pass', 'st.runners': 'Runner', 'st.executed': 'Đã chạy trong release',
      'st.flaky': 'Test flaky', 'st.aiRuns': 'Lần chạy bằng AI', 'st.bugs': 'Bug đang mở',
      'chart.title': 'Kết quả chạy test', 'chart.sub': '7 ngày gần nhất theo từng ngày', 'chart.today': 'Hôm nay', 'chart.7d': '7 ngày', 'chart.30d': '30 ngày',
      'chart.runs': 'Lượt chạy test case', 'chart.pass': 'Pass', 'chart.peak': 'Cao nhất / ngày', 'chart.legendRuns': 'Lượt chạy',
      'th.tcid': 'TC ID', 'th.scenario': 'Kịch bản', 'th.priority': 'Ưu tiên', 'th.auto': 'Auto', 'th.latest': 'Gần nhất', 'th.actions': 'Thao tác',
      'tbl.selected': 'Đã chọn {n} test case', 'tbl.assign': 'Gán người chạy', 'tbl.addRun': 'Thêm vào lần chạy', 'tbl.unselect': 'Bỏ chọn',
      'pg.info': 'Hiển thị {a}–{b} / {n} test case', 'pg.size': 'Số dòng', 'pg.prev': 'Trang trước', 'pg.next': 'Trang sau',
      'menu.duplicate': 'Nhân bản', 'menu.history': 'Lịch sử phiên bản', 'menu.deprecate': 'Gắn @Deprecated',
      'dlg.title': 'Thu hồi token của runner?', 'dlg.text': 'Runner may-tester-01 sẽ ngừng nhận job ngay. Muốn chạy lại phải cấp token mới.',
      'dlg.confirm': 'Thu hồi', 'dlg.open': 'Mở hộp xác nhận',
      'btn.copy': 'Sao chép', 'col.title': 'Tuỳ chỉnh cột', 'col.reset': 'Đặt lại', 'col.unpin': 'Bỏ ghim', 'col.show': 'Hiện hoặc ẩn cột', 'col.left': 'Ghim trái', 'col.right': 'Ghim phải', 'flt.toggle': 'Bộ lọc',
      'cal.today': 'Hôm nay', 'cal.clear': 'Xoá', 'cal.prev': 'Tháng trước', 'cal.next': 'Tháng sau', 'cal.pick': 'Chọn ngày', 'cal.days': 'ngày',
      'cal.month': 'Chọn tháng', 'cal.year': 'Chọn năm', 'cal.prevYear': 'Năm trước', 'cal.nextYear': 'Năm sau', 'cal.prevYears': '12 năm trước', 'cal.nextYears': '12 năm sau',
      'dd.search': 'Tìm…', 'dd.empty': 'Không có lựa chọn phù hợp', 'pw.show': 'Hiện mật khẩu', 'pw.hide': 'Ẩn mật khẩu',
      'file.change': 'Đổi file', 'file.clear': 'Bỏ chọn file', 'file.badType': 'Sai loại file. Chỉ nhận {acc}', 'file.tooBig': 'File quá {mb} MB',
      'page.title': 'Test case', 'page.sub': 'Đăng nhập · LOGIN · phủ 40/40 requirement'
    },
    en: {
      'nav.overview': 'Overview', 'nav.testing': 'Testing', 'nav.requirements': 'Requirements', 'nav.testcases': 'Test cases',
      'nav.plans': 'Plans', 'nav.runs': 'Test runs', 'nav.bugs': 'Bugs', 'nav.automation': 'Automation', 'nav.runners': 'Runners',
      'nav.trace': 'Traceability', 'nav.system': 'System', 'nav.uikit': 'UI Kit', 'nav.appearance': 'Appearance settings',
      'role.lead': 'Test Lead', 'top.search': 'Search TC, REQ, bugs…', 'top.system': 'System',
      'set.theme': 'Theme', 'set.light': 'Light', 'set.dark': 'Dark', 'set.system': 'Follow system', 'set.primary': 'Main button color', 'set.accent': 'Selection color',
      'set.sidebar': 'Sidebar color', 'set.custom': 'Custom', 'set.apply': 'Apply', 'set.density': 'Density', 'set.textsize': 'Text size', 'set.weight': 'Text weight', 'set.weight.default': 'Bold', 'set.weight.medium': 'Medium', 'set.weight.light': 'Light',
      'set.compact': 'Compact', 'set.default': 'Default', 'set.comfortable': 'Comfortable', 'set.lang': 'Language',
      'btn.newRun': 'Create test run', 'btn.aiRun': 'Run with AI agent', 'btn.sync': 'Sync from repository', 'btn.details': 'View details',
      'btn.cancel': 'Cancel', 'btn.clearFilter': 'Clear filters', 'btn.preview': 'Preview', 'btn.revoke': 'Revoke token',
      'btn.approve': 'Approve', 'btn.export': 'Export to Excel', 'btn.locked': 'Locked', 'btn.search': 'Search', 'btn.edit': 'Edit', 'btn.more': 'More',
      'btn.save': 'Save changes', 'btn.saving': 'Saving…', 'btn.filter': 'Filter results', 'btn.viewAll': 'View all',
      'f.title': 'Test case title', 'f.titleHelp': 'A short sentence describing the expected behavior.', 'f.prefix': 'Module prefix',
      'f.prefixErr': 'Prefix LOGIN already exists in this project', 'f.platform': 'Platform', 'f.module': 'Module', 'f.note': 'Note when marking Fail',
      'f.notePh': 'Which step failed and what you saw', 'f.password': 'Runner password', 'f.date': 'Due date', 'f.expires': 'Expires (with shortcuts)', 'f.file': 'Import test cases from file',
      'f.fileTitle': 'Click to choose a file or drag and drop it here', 'f.fileMeta': '.md, .csv, .xlsx · up to 5 MB', 'f.fileBtn': 'Choose file',
      'f.smoke': 'Only @Smoke test cases', 'f.deprecated': 'Include @Deprecated test cases', 'f.autoQueue': 'Send failed results to the review queue',
      'f.agent': 'Test agent', 'f.searchPh': 'Search by TC ID, scenario, tag…',
      'flt.module': 'Module', 'flt.priority': 'Priority', 'flt.result': 'Latest result', 'flt.from': 'Updated from', 'flt.to': 'Updated to',
      'opt.all': 'All', 'opt.allModules': 'All modules', 'opt.allPriority': 'All priorities', 'opt.allResults': 'All results',
      'res.pass': 'Pass', 'res.fail': 'Fail', 'res.blocked': 'Blocked', 'res.skipped': 'Skipped', 'res.none': 'Not run',
      'st.tc': 'Test cases', 'st.req': 'Requirements', 'st.passRate': 'Pass rate', 'st.runners': 'Runners', 'st.executed': 'Executed in release',
      'st.flaky': 'Flaky tests', 'st.aiRuns': 'AI-driven runs', 'st.bugs': 'Open bugs',
      'chart.title': 'Test run results', 'chart.sub': 'Last 7 days, by day', 'chart.today': 'Today', 'chart.7d': '7 days', 'chart.30d': '30 days',
      'chart.runs': 'Test case executions', 'chart.pass': 'Passed', 'chart.peak': 'Peak per day', 'chart.legendRuns': 'Executions',
      'th.tcid': 'TC ID', 'th.scenario': 'Scenario', 'th.priority': 'Priority', 'th.auto': 'Automated', 'th.latest': 'Latest', 'th.actions': 'Actions',
      'tbl.selected': '{n} test cases selected', 'tbl.assign': 'Assign tester', 'tbl.addRun': 'Add to test run', 'tbl.unselect': 'Clear selection',
      'pg.info': 'Showing {a}–{b} of {n} test cases', 'pg.size': 'Rows per page', 'pg.prev': 'Previous page', 'pg.next': 'Next page',
      'menu.duplicate': 'Duplicate', 'menu.history': 'Version history', 'menu.deprecate': 'Mark as @Deprecated',
      'dlg.title': 'Revoke this runner token?', 'dlg.text': 'Runner may-tester-01 will stop receiving jobs immediately. A new token is needed to run again.',
      'dlg.confirm': 'Revoke', 'dlg.open': 'Open confirmation dialog',
      'btn.copy': 'Copy', 'col.title': 'Customize columns', 'col.reset': 'Reset', 'col.unpin': 'Unpin all', 'col.show': 'Show or hide column', 'col.left': 'Pin left', 'col.right': 'Pin right', 'flt.toggle': 'Filters',
      'cal.today': 'Today', 'cal.clear': 'Clear', 'cal.prev': 'Previous month', 'cal.next': 'Next month', 'cal.pick': 'Choose date', 'cal.days': 'days',
      'cal.month': 'Pick a month', 'cal.year': 'Pick a year', 'cal.prevYear': 'Previous year', 'cal.nextYear': 'Next year', 'cal.prevYears': 'Previous 12 years', 'cal.nextYears': 'Next 12 years',
      'dd.search': 'Search…', 'dd.empty': 'No matching options', 'pw.show': 'Show password', 'pw.hide': 'Hide password',
      'file.change': 'Change file', 'file.clear': 'Remove file', 'file.badType': 'Wrong file type. Accepted: {acc}', 'file.tooBig': 'File is larger than {mb} MB',
      'page.title': 'Test cases', 'page.sub': 'Login · LOGIN · 40/40 requirements covered'
    }
  };
  function t(key, vars) {
    var s = (DICT[lang()] && DICT[lang()][key]) || DICT.vi[key] || key;
    if (vars) Object.keys(vars).forEach(function (k) { s = s.split('{' + k + '}').join(vars[k]); });
    return s;
  }
  function fmtNum(n) { return Number(n).toLocaleString(lang() === 'en' ? 'en-US' : 'vi-VN'); }
  function applyI18n(root) {
    $$('[data-i18n]', root).forEach(function (el) { el.textContent = t(el.getAttribute('data-i18n')); });
    $$('[data-i18n-ph]', root).forEach(function (el) { el.setAttribute('placeholder', t(el.getAttribute('data-i18n-ph'))); });
    $$('[data-i18n-label]', root).forEach(function (el) { el.setAttribute('aria-label', t(el.getAttribute('data-i18n-label'))); });
    $$('[data-i18n-tip]', root).forEach(function (el) { el.setAttribute('data-tip', t(el.getAttribute('data-i18n-tip'))); });
    $$('[data-num]', root).forEach(function (el) { el.textContent = fmtNum(el.getAttribute('data-num')) + (el.getAttribute('data-suffix') || ''); });
    $$('option[data-i18n-opt]', root).forEach(function (o) { o.textContent = t(o.getAttribute('data-i18n-opt')); });
    /* Bảng dạng thẻ trên điện thoại: nhãn từng ô lấy từ tiêu đề cột (đổi theo ngôn ngữ) */
    $$('table.table--stack', root).forEach(function (tb) {
      var heads = tb.tHead ? Array.prototype.slice.call(tb.tHead.rows[0].cells) : [];
      Array.prototype.forEach.call(tb.tBodies[0] ? tb.tBodies[0].rows : [], function (tr) {
        Array.prototype.forEach.call(tr.cells, function (c, i) {
          var h = heads[i];
          c.setAttribute('data-label', !h || h.querySelector('.sr-only') || h.querySelector('input') ? '' : h.textContent.trim());
        });
      });
    });
    refreshers.forEach(function (fn) { fn(); });
  }
  var refreshers = [];

  /* ================= Nền chung cho popover ================= */
  var openPop = null; /* { close(focusTrigger) } của popover đang mở */
  function closeOpen(focus) { if (openPop) { var p = openPop; openPop = null; p.close(focus); } }
  document.addEventListener('mousedown', function (e) {
    if (openPop && !openPop.wrap.contains(e.target)) closeOpen(false);
  });
  /* Đặt popover theo toạ độ màn hình (position: fixed) để khung có overflow (bảng cuộn ngang, thẻ) không cắt mất.
     Tự lật lên trên khi phía dưới không đủ chỗ; trang cuộn hoặc đổi cỡ thì đóng lại (như LMS: strategy fixed). */
  function placeUp(wrap, trigger, pop) {
    var r = trigger.getBoundingClientRect();
    pop.style.position = 'fixed';
    /* dropdown, menu: rộng ít nhất bằng ô; lịch: rộng cố định, canh mép trái ô */
    pop.style.minWidth = pop.classList.contains('calendar') ? '' : r.width + 'px';
    pop.style.bottom = 'auto';
    var w = pop.offsetWidth, h = pop.offsetHeight, gap = 6;
    var below = window.innerHeight - r.bottom, up = below < h + gap + 8 && r.top > below;
    var top = up ? r.top - h - gap : r.bottom + gap;
    var left = pop.classList.contains('popover--end') ? r.right - w : r.left;
    left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
    pop.style.top = Math.max(8, top) + 'px';
    pop.style.left = left + 'px';
    wrap.classList.toggle('is-up', up);
  }
  /* Trang cuộn / đổi cỡ: popover đi theo ô; ô ra khỏi màn hình thì đóng */
  function follow(e) {
    if (!openPop || (e && e.target.nodeType === 1 && openPop.wrap.contains(e.target))) return;
    var r = openPop.trigger.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight) closeOpen(false);
    else placeUp(openPop.wrap, openPop.trigger, openPop.pop);
  }
  window.addEventListener('scroll', follow, true);
  window.addEventListener('resize', follow);
  /* Cuộn danh sách tới mục, không kéo theo trang */
  function keepInList(list, li) {
    if (!li) return;
    var top = li.offsetTop, bottom = top + li.offsetHeight;
    if (top < list.scrollTop) list.scrollTop = top;
    else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
  }
  function linkLabel(native, trigger) {
    if (!native.id) return;
    var label = document.querySelector('label[for="' + native.id + '"]');
    trigger.id = native.id + '-trigger';
    if (label) {
      label.htmlFor = trigger.id;
      if (!label.id) label.id = native.id + '-label';
      trigger.setAttribute('aria-labelledby', label.id + ' ' + trigger.id);
    }
  }

  /* ================= Dropdown ================= */
  function enhanceSelect(sel) {
    if (sel.dataset.tmReady) return;
    sel.dataset.tmReady = '1';
    var wrap = document.createElement('div');
    wrap.className = 'dropdown';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('dropdown__native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'select dropdown__trigger' + (sel.classList.contains('select-sm') ? ' select-sm' : '');
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    var val = document.createElement('span');
    val.className = 'dropdown__value';
    btn.appendChild(val);
    btn.insertAdjacentHTML('beforeend', CHEV);
    wrap.appendChild(btn);
    linkLabel(sel, btn);

    var pop = document.createElement('div');
    pop.className = 'popover';
    pop.hidden = true;
    var search = null;
    if (sel.options.length >= 8 || sel.dataset.search === 'true') {
      search = document.createElement('input');
      search.type = 'text';
      search.className = 'input dropdown__search';
      search.setAttribute('role', 'combobox');
      search.setAttribute('aria-expanded', 'true');
      search.setAttribute('aria-autocomplete', 'list');
      pop.appendChild(search);
    }
    var list = document.createElement('ul');
    list.className = 'dropdown__list';
    list.setAttribute('role', 'listbox');
    list.id = nextId('lb');
    list.tabIndex = -1;
    btn.setAttribute('aria-controls', list.id);
    if (search) search.setAttribute('aria-controls', list.id);
    var empty = document.createElement('li');
    empty.className = 'dropdown__empty';
    empty.setAttribute('role', 'presentation');
    empty.hidden = true;
    pop.appendChild(list);
    wrap.appendChild(pop);

    var items = [], active = -1;
    function build() {
      list.innerHTML = '';
      items = Array.prototype.map.call(sel.options, function (o, i) {
        var li = document.createElement('li');
        li.className = 'dropdown__opt';
        li.id = list.id + '-' + i;
        li.setAttribute('role', 'option');
        li.textContent = o.textContent;
        if (o.disabled) li.setAttribute('aria-disabled', 'true');
        list.appendChild(li);
        return li;
      });
      list.appendChild(empty);
      render();
    }
    function render() {
      var o = sel.options[sel.selectedIndex];
      val.textContent = o ? o.textContent : '';
      val.classList.toggle('is-placeholder', !o || o.value === '');
      items.forEach(function (li, i) { li.setAttribute('aria-selected', String(i === sel.selectedIndex)); });
      if (search) { search.placeholder = t('dd.search'); search.setAttribute('aria-label', t('dd.search')); }
      empty.textContent = t('dd.empty');
    }
    function shown() { return items.filter(function (li) { return !li.hidden && li.getAttribute('aria-disabled') !== 'true'; }); }
    function setActive(li) {
      items.forEach(function (x) { x.classList.toggle('is-active', x === li); });
      active = li ? items.indexOf(li) : -1;
      (search || list).setAttribute('aria-activedescendant', li ? li.id : '');
      keepInList(list, li);
    }
    function filter(q) {
      q = q.trim().toLowerCase();
      items.forEach(function (li) { li.hidden = !!q && li.textContent.toLowerCase().indexOf(q) < 0; });
      var v = shown();
      empty.hidden = v.length > 0;
      setActive(v[0] || null);
    }
    function move(d) {
      var v = shown(); if (!v.length) return;
      var i = v.indexOf(items[active]);
      i = i < 0 ? 0 : Math.max(0, Math.min(v.length - 1, i + d));
      setActive(v[i]);
    }
    function open() {
      closeOpen(false);
      pop.hidden = false;
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      placeUp(wrap, btn, pop);
      setActive(items[sel.selectedIndex] || shown()[0]);
      (search || list).focus({ preventScroll: true });
      openPop = { wrap: wrap, close: close, trigger: btn, pop: pop };
    }
    function close(focus) {
      pop.hidden = true;
      wrap.classList.remove('is-open', 'is-up');
      btn.setAttribute('aria-expanded', 'false');
      if (search) { search.value = ''; filter(''); }
      if (openPop && openPop.wrap === wrap) openPop = null;
      if (focus) btn.focus({ preventScroll: true });
    }
    function choose(i) {
      if (i < 0 || items[i].getAttribute('aria-disabled') === 'true') return;
      if (sel.selectedIndex !== i) {
        sel.selectedIndex = i;
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }
      render();
      close(true);
    }
    var typed = '', typedAt = 0;
    function keys(e) {
      switch (e.key) {
        case 'ArrowDown': e.preventDefault(); move(1); break;
        case 'ArrowUp': e.preventDefault(); move(-1); break;
        case 'Home': if (!search) { e.preventDefault(); setActive(shown()[0]); } break;
        case 'End': if (!search) { e.preventDefault(); var v = shown(); setActive(v[v.length - 1]); } break;
        case 'Enter': e.preventDefault(); choose(active); break;
        case 'Escape': e.preventDefault(); close(true); break;
        case 'Tab': close(false); break;
        default:
          if (!search && e.key.length === 1) { /* gõ chữ đầu để nhảy tới lựa chọn */
            var now = Date.now(); typed = (now - typedAt > 700 ? '' : typed) + e.key.toLowerCase(); typedAt = now;
            var hit = shown().filter(function (li) { return li.textContent.toLowerCase().indexOf(typed) === 0; })[0];
            if (hit) setActive(hit);
          }
      }
    }
    btn.addEventListener('click', function () { if (pop.hidden) open(); else close(true); });
    btn.addEventListener('keydown', function (e) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].indexOf(e.key) >= 0) { e.preventDefault(); open(); }
    });
    list.addEventListener('keydown', keys);
    if (search) { search.addEventListener('keydown', keys); search.addEventListener('input', function () { filter(search.value); }); }
    list.addEventListener('mousemove', function (e) { var li = e.target.closest('.dropdown__opt'); if (li && !li.classList.contains('is-active')) setActive(li); });
    list.addEventListener('click', function (e) { var li = e.target.closest('.dropdown__opt'); if (li) choose(items.indexOf(li)); });
    sel.addEventListener('change', render);
    refreshers.push(build);
    build();
  }

  /* ================= Chọn ngày ================= */
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function parseIso(s) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || ''); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null; }
  function display(d) { return lang() === 'en' ? pad(d.getMonth() + 1) + '/' + pad(d.getDate()) + '/' + d.getFullYear() : pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear(); }
  function enhanceDate(input) {
    if (input.dataset.tmReady) return;
    input.dataset.tmReady = '1';
    input.type = 'hidden';
    var wrap = document.createElement('div');
    wrap.className = 'dropdown';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'select date-trigger';
    btn.setAttribute('aria-haspopup', 'dialog');
    btn.setAttribute('aria-expanded', 'false');
    var val = document.createElement('span');
    val.className = 'dropdown__value';
    btn.appendChild(val);
    btn.insertAdjacentHTML('beforeend', CAL);
    wrap.appendChild(btn);
    linkLabel(input, btn);

    var pop = document.createElement('div');
    pop.className = 'popover calendar';
    pop.setAttribute('role', 'dialog');
    pop.hidden = true;
    pop.innerHTML =
      '<div class="calendar__head">' +
      '<button type="button" class="btn btn-ghost btn-icon btn-sm" data-step="-1"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>' +
      '<div class="calendar__title">' +
      '<button type="button" class="calendar__switch" data-view="months" aria-expanded="false"><span></span><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>' +
      '<button type="button" class="calendar__switch" data-view="years" aria-expanded="false"><span></span><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>' +
      '</div>' +
      '<button type="button" class="btn btn-ghost btn-icon btn-sm" data-step="1"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>' +
      '</div><div class="calendar__grid" role="grid" tabindex="0"></div>' +
      '<div class="calendar__foot"><button type="button" class="btn btn-ghost btn-sm" data-act="clear"></button><button type="button" class="btn btn-soft btn-sm" data-act="today"></button></div>';
    wrap.appendChild(pop);
    var grid = pop.querySelector('.calendar__grid');
    var mode = 'days', focusDay; /* mode: days | months | years */
    var quick = (input.dataset.days || '').split(',').filter(Boolean).map(Number);
    var ahead = function (n) { var d = new Date(); return iso(new Date(d.getFullYear(), d.getMonth(), d.getDate() + n)); };
    var min = quick.length ? ahead(1) : '', max = quick.length ? ahead(quick[quick.length - 1]) : '9999';
    var outside = function (from, to) { return (to || from) < min || from > max; };
    var clamp = function (d) { return iso(d) < min ? parseIso(min) : iso(d) > max ? parseIso(max) : d; };
    if (quick.length) {
      pop.insertAdjacentHTML('afterbegin', '<div class="calendar__presets">' + quick.map(function (n) { return '<button type="button" class="chip" data-quick="' + n + '"></button>'; }).join('') + '</div>');
      pop.querySelector('.calendar__foot').style.display = 'none';
    }

    function renderTrigger() {
      var d = parseIso(input.value);
      val.textContent = d ? display(d) : (lang() === 'en' ? 'mm/dd/yyyy' : 'dd/mm/yyyy');
      val.classList.toggle('is-placeholder', !d);
      pop.setAttribute('aria-label', t('cal.pick'));
      pop.querySelector('[data-act="clear"]').textContent = t('cal.clear');
      pop.querySelector('[data-act="today"]').textContent = t('cal.today');
    }
    function renderGrid() {
      var loc = lang() === 'en' ? 'en-US' : 'vi-VN';
      var year = focusDay.getFullYear(), month = focusDay.getMonth(), unit = { days: '', months: 'Year', years: 'Years' }[mode];
      var monthName = function (m) { var n = new Date(2024, m, 1).toLocaleDateString(loc, { month: 'long' }); return n.charAt(0).toUpperCase() + n.slice(1); };
      $$('.calendar__switch', pop).forEach(function (b) {
        var isYear = b.dataset.view === 'years', text = isYear ? String(year) : monthName(month);
        b.firstChild.textContent = text;
        b.setAttribute('aria-expanded', String(mode === b.dataset.view));
        b.setAttribute('aria-label', t(isYear ? 'cal.year' : 'cal.month') + ': ' + text);
      });
      pop.querySelector('[data-step="-1"]').setAttribute('aria-label', t('cal.prev' + unit));
      pop.querySelector('[data-step="1"]').setAttribute('aria-label', t('cal.next' + unit));
      $$('[data-quick]', pop).forEach(function (b) {
        b.textContent = b.dataset.quick + ' ' + t('cal.days');
        b.setAttribute('aria-pressed', String(ahead(+b.dataset.quick) === input.value));
      });
      grid.classList.toggle('calendar__grid--period', mode !== 'days');
      if (mode !== 'days') {
        var chosen = parseIso(input.value), now = new Date(), y0 = Math.floor(year / 12) * 12, cells = '';
        for (var c = 0; c < 12; c++) {
          var y = mode === 'years' ? y0 + c : year, m = mode === 'years' ? month : c;
          var same = function (x) { return !!x && x.getFullYear() === y && (mode === 'years' || x.getMonth() === m); };
          cells += '<button type="button" role="gridcell" tabindex="-1" class="calendar__day' + (same(now) ? ' is-today' : '') + (same(focusDay) ? ' is-active' : '') + '" data-year="' + y + '" data-month="' + m + '"' + (outside(iso(new Date(y, mode === 'years' ? 0 : m, 1)), iso(new Date(y, mode === 'years' ? 12 : m + 1, 0))) ? ' disabled' : '') + ' aria-selected="' + same(chosen) + '">' + (mode === 'years' ? y : monthName(m)) + '</button>';
        }
        grid.innerHTML = cells;
        return;
      }
      var dows = lang() === 'en' ? ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] : ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
      var first = new Date(year, month, 1);
      var start = new Date(first); start.setDate(1 - ((first.getDay() + 6) % 7)); /* tuần bắt đầu thứ Hai */
      var sel = input.value, today = iso(new Date());
      var html = dows.map(function (d) { return '<div class="calendar__dow" role="columnheader">' + d + '</div>'; }).join('');
      for (var i = 0; i < 42; i++) {
        var d = new Date(start); d.setDate(start.getDate() + i);
        var k = iso(d);
        var cls = 'calendar__day' + (d.getMonth() !== month ? ' is-other' : '') + (k === today ? ' is-today' : '') + (k === iso(focusDay) ? ' is-active' : '');
        html += '<button type="button" role="gridcell" tabindex="-1" class="' + cls + '" data-day="' + k + '"' + (outside(k) ? ' disabled' : '') + ' aria-selected="' + (k === sel) + '" aria-label="' + d.toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) + '">' + d.getDate() + '</button>';
      }
      grid.innerHTML = html;
    }
    function open() {
      closeOpen(false);
      focusDay = clamp(parseIso(input.value) || new Date());
      mode = 'days';
      renderGrid();
      pop.hidden = false;
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      placeUp(wrap, btn, pop);
      grid.focus({ preventScroll: true });
      openPop = { wrap: wrap, close: close, trigger: btn, pop: pop };
    }
    function close(focus) {
      pop.hidden = true;
      wrap.classList.remove('is-open', 'is-up');
      btn.setAttribute('aria-expanded', 'false');
      if (openPop && openPop.wrap === wrap) openPop = null;
      if (focus) btn.focus({ preventScroll: true });
    }
    function pick(k) {
      input.value = k;
      input.dispatchEvent(new Event('change', { bubbles: true }));
      renderTrigger();
      close(true);
    }
    function moveTo(year, month) { /* giữ nguyên ngày; tháng mới ngắn hơn thì lấy ngày cuối tháng */
      var last = new Date(year, month + 1, 0).getDate();
      focusDay = clamp(new Date(year, month, Math.min(focusDay.getDate(), last)));
      renderGrid();
    }
    function step(n) { /* sang tháng, sang năm hoặc sang 12 năm khác theo màn đang xem */
      if (mode === 'days') moveTo(focusDay.getFullYear(), focusDay.getMonth() + n);
      else moveTo(focusDay.getFullYear() + n * (mode === 'years' ? 12 : 1), focusDay.getMonth());
    }
    function show(next) { mode = next; renderGrid(); grid.focus({ preventScroll: true }); }
    btn.addEventListener('click', function () { if (pop.hidden) open(); else close(true); });
    btn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown') { e.preventDefault(); open(); } });
    pop.addEventListener('click', function (e) {
      var arrow = e.target.closest('[data-step]');
      if (arrow) { step(+arrow.dataset.step); return; }
      var sw = e.target.closest('[data-view]');
      if (sw) { show(mode === sw.dataset.view ? 'days' : sw.dataset.view); return; }
      var period = e.target.closest('[data-year]');
      if (period) { moveTo(+period.dataset.year, +period.dataset.month); show('days'); return; }
      var fast = e.target.closest('[data-quick]');
      if (fast) { pick(ahead(+fast.dataset.quick)); return; }
      var day = e.target.closest('[data-day]');
      if (day) { pick(day.dataset.day); return; }
      var act = e.target.closest('[data-act]');
      if (act && act.dataset.act === 'today') pick(iso(new Date()));
      if (act && act.dataset.act === 'clear') pick('');
    });
    pop.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); if (mode !== 'days') show('days'); else close(true); return; }
      if (e.target !== grid) return;
      var move = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: mode === 'days' ? -7 : -3, ArrowDown: mode === 'days' ? 7 : 3 }[e.key];
      var y = focusDay.getFullYear(), m = focusDay.getMonth();
      if (e.key === 'PageUp' || e.key === 'PageDown') { e.preventDefault(); step(e.key === 'PageUp' ? -1 : 1); }
      else if (move) {
        e.preventDefault();
        if (mode === 'years') moveTo(y + move, m);
        else if (mode === 'months') moveTo(y, m + move);
        else { focusDay = clamp(new Date(y, m, focusDay.getDate() + move)); renderGrid(); }
      } else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (mode === 'days') pick(iso(focusDay)); else show('days'); }
    });
    refreshers.push(function () { renderTrigger(); if (!pop.hidden) renderGrid(); });
    renderTrigger();
  }

  /* ================= Mật khẩu ================= */
  function enhancePassword(box) {
    var input = box.querySelector('input');
    var btn = box.querySelector('.password__toggle');
    if (!input || !btn || btn.dataset.tmReady) return;
    btn.dataset.tmReady = '1';
    var EYE = '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    var EYE_OFF = '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
    function render() {
      var shown = input.type === 'text';
      btn.innerHTML = shown ? EYE_OFF : EYE;
      btn.setAttribute('aria-pressed', String(shown));
      btn.setAttribute('aria-label', t(shown ? 'pw.hide' : 'pw.show'));
    }
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); }); /* giữ con trỏ trong ô */
    btn.addEventListener('click', function () { input.type = input.type === 'password' ? 'text' : 'password'; render(); });
    if (input.form) input.form.addEventListener('submit', function () { input.type = 'password'; render(); });
    refreshers.push(render);
    render();
  }

  /* ================= Chọn file ================= */
  function enhanceFile(box) {
    var input = box.querySelector('.file__input');
    if (!input || input.dataset.tmReady) return;
    input.dataset.tmReady = '1';
    input.title = '';
    var titleEl = box.querySelector('.file__title'), metaEl = box.querySelector('.file__meta'), btnEl = box.querySelector('.file__btn');
    var clear = box.querySelector('.file__clear');
    function fmtSize(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    function check(f) {
      var acc = (input.accept || '').split(',').map(function (x) { return x.trim().toLowerCase(); }).filter(Boolean);
      var name = f.name.toLowerCase();
      if (acc.length && !acc.some(function (a) { return a.charAt(0) === '.' ? name.slice(-a.length) === a : f.type === a; })) return t('file.badType', { acc: acc.join(', ') });
      var mb = parseFloat(input.dataset.maxMb || '0');
      if (mb && f.size > mb * 1048576) return t('file.tooBig', { mb: mb });
      return '';
    }
    function render() {
      var f = input.files && input.files[0];
      var err = f ? check(f) : '';
      box.classList.toggle('has-file', !!f && !err);
      box.classList.toggle('is-invalid', !!err);
      input.setCustomValidity(err);
      titleEl.textContent = f ? f.name : t(titleEl.dataset.i18n || 'f.fileTitle');
      metaEl.textContent = err || (f ? fmtSize(f.size) : t(metaEl.dataset.i18n || 'f.fileMeta'));
      if (btnEl) btnEl.textContent = t(f ? 'file.change' : 'f.fileBtn');
      if (clear) { clear.hidden = !f; clear.setAttribute('aria-label', t('file.clear')); }
    }
    input.addEventListener('change', render);
    ['dragenter', 'dragover'].forEach(function (ev) { box.addEventListener(ev, function () { box.classList.add('is-drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { box.addEventListener(ev, function () { box.classList.remove('is-drag'); }); });
    if (clear) clear.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); input.value = ''; render(); input.focus(); });
    refreshers.push(render);
    render();
  }

  /* ================= Menu thao tác ================= */
  function enhanceMenu(btn) {
    if (btn.dataset.tmReady) return;
    btn.dataset.tmReady = '1';
    var menu = document.getElementById(btn.getAttribute('aria-controls'));
    if (!menu) return;
    var wrap = btn.parentNode;
    wrap.classList.add('dropdown');
    btn.setAttribute('aria-haspopup', 'menu');
    btn.setAttribute('aria-expanded', 'false');
    menu.hidden = true;
    var items = function () { return $$('.menu__item', menu); };
    function open() {
      closeOpen(false);
      menu.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      wrap.classList.add('is-open');
      placeUp(wrap, btn, menu);
      items()[0].focus({ preventScroll: true });
      openPop = { wrap: wrap, close: close, trigger: btn, pop: menu };
    }
    function close(focus) {
      menu.hidden = true;
      btn.setAttribute('aria-expanded', 'false');
      wrap.classList.remove('is-open', 'is-up');
      if (openPop && openPop.wrap === wrap) openPop = null;
      if (focus) btn.focus({ preventScroll: true });
    }
    btn.addEventListener('click', function () { if (menu.hidden) open(); else close(true); });
    menu.addEventListener('keydown', function (e) {
      var list = items(), i = list.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); list[(i + 1) % list.length].focus(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
      else if (e.key === 'Escape') { e.preventDefault(); close(true); }
      else if (e.key === 'Tab') close(false);
    });
    menu.addEventListener('click', function (e) { if (e.target.closest('.menu__item')) close(true); });
  }

  /* ================= Hộp thoại ================= */
  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-tm-open]');
    if (opener) { var d = document.getElementById(opener.getAttribute('data-tm-open')); if (d && d.showModal) d.showModal(); return; }
    var closer = e.target.closest('[data-tm-close]');
    if (closer) { var dlg = closer.closest('dialog'); if (dlg) dlg.close(); return; }
    if (e.target.tagName === 'DIALOG') e.target.close(); /* bấm ra nền ngoài hộp */
  });

  /* ================= Ô nhiều dòng tự giãn ================= */
  function autosize(ta) {
    if (ta.dataset.tmReady) return;
    ta.dataset.tmReady = '1';
    var fit = function () { ta.style.height = 'auto'; ta.style.height = ta.scrollHeight + 2 + 'px'; };
    ta.addEventListener('input', fit);
    refreshers.push(fit);
    fit();
  }

  /* ================= Thu / mở khung ================= */
  function enhanceToggle(btn) {
    if (btn.dataset.tmReady) return;
    btn.dataset.tmReady = '1';
    btn.addEventListener('click', function () {
      var box = document.getElementById(btn.getAttribute('aria-controls'));
      box.hidden = !box.hidden;
      btn.setAttribute('aria-expanded', String(!box.hidden));
      btn.classList.toggle('btn-soft', !box.hidden);
    });
  }

  /* ================= Thanh cuộn: ẩn, đang cuộn hoặc chuột tới gần mới hiện (app: lib/scrollbars.ts) ================= */
  var html = document.documentElement;
  var timers = new WeakMap();
  html.setAttribute('data-scrollbar', 'auto');
  document.addEventListener('scroll', function (e) {
    var el = e.target === document ? html : e.target;
    el.setAttribute('data-scrolling', '');
    clearTimeout(timers.get(el));
    timers.set(el, setTimeout(function () { el.removeAttribute('data-scrolling'); }, 900));
  }, { capture: true, passive: true });
  document.addEventListener('pointermove', function (e) {
    html.toggleAttribute('data-scroll-near', e.pointerType === 'mouse' && e.clientX >= window.innerWidth - 32);
  }, { passive: true });
  html.addEventListener('pointerleave', function () { html.removeAttribute('data-scroll-near'); });

  /* ================= Khởi động ================= */
  function init(root) {
    $$('select[data-tm-select]', root).forEach(enhanceSelect);
    $$('input[data-tm-date]', root).forEach(enhanceDate);
    $$('.password', root).forEach(enhancePassword);
    $$('.file', root).forEach(enhanceFile);
    $$('[data-tm-menu]', root).forEach(enhanceMenu);
    $$('[data-tm-toggle]', root).forEach(enhanceToggle);
    $$('textarea[data-autosize]', root).forEach(autosize);
    applyI18n(root);
  }
  window.TMKit = { init: init, t: t, fmtNum: fmtNum, applyI18n: applyI18n };
  if (window.TMTheme) window.TMTheme.onChange(function () { applyI18n(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { init(); });
  else init();
})();
