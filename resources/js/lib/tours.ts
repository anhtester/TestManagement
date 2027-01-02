/**
 * Các bước của từng tour (components/tour/tour.tsx). title / text là khoá dịch (lang/*.json, tour.*).
 * el: selector phần tử cần khoanh (mảng = khoanh hợp các khung); bỏ trống = bước giữa màn hình. alt: phần tử thay thế khi
 * el đang ẩn (menu bên trên điện thoại nằm sau nút mở menu).
 * Thứ tự (người dùng chốt 22-12-2026): cài đặt, cấu hình trước, rồi mới tới dự án và việc hằng ngày.
 * Trang có tour: dashboard, Tổng quan dự án (tour riêng ở dưới) và mọi trang trong PAGES (tour chung: tiêu đề + các
 * thành phần có trên trang). Thêm trang mới: thêm tên trang vào PAGES và chữ tour.page.<tên>.
 */
/** Khoá lưu ở users.onboarding: tên trang Inertia (projects/test-cases), riêng Tổng quan dự án là 'project' */
export type TourKey = string;

export type TourStep = {
    el?: string | string[];
    alt?: string;
    title: string;
    text: string;
};

/** Nút mở menu bên (điện thoại, hoặc khi menu đang ẩn) */
const MENU = '[data-sidebar="trigger"]';

const nav = (key: string) => `[data-tour="${key}"]`;

/** Tổng quan, ngay sau lần đăng nhập đầu tiên */
export function dashboardTour(isAdmin: boolean): TourStep[] {
    return [
        {
            title: 'tour.dashboard.welcome_title',
            text: 'tour.dashboard.welcome_text',
        },
        {
            el: nav('account'),
            title: 'tour.dashboard.settings_title',
            text: 'tour.dashboard.settings_text',
        },
        {
            el: nav('prefs'),
            title: 'tour.dashboard.prefs_title',
            text: 'tour.dashboard.prefs_text',
        },
        ...(isAdmin
            ? [
                  {
                      el: nav('nav.group.admin'),
                      alt: MENU,
                      title: 'tour.dashboard.admin_title',
                      text: 'tour.dashboard.admin_text',
                  },
              ]
            : []),
        {
            el: nav('nav.projects'),
            alt: MENU,
            title: 'tour.dashboard.projects_title',
            text: isAdmin
                ? 'tour.dashboard.projects_text_admin'
                : 'tour.dashboard.projects_text',
        },
        {
            el: nav('nav.guide'),
            alt: MENU,
            title: 'tour.dashboard.guide_title',
            text: 'tour.dashboard.guide_text',
        },
        {
            el: nav('search'),
            title: 'tour.dashboard.search_title',
            text: 'tour.dashboard.search_text',
        },
        {
            el: nav('notifications'),
            title: 'tour.dashboard.bell_title',
            text: 'tour.dashboard.bell_text',
        },
        {
            el: nav('dashboard-stats'),
            title: 'tour.dashboard.stats_title',
            text: 'tour.dashboard.stats_text',
        },
        {
            el: nav('dashboard-attention'),
            title: 'tour.dashboard.attention_title',
            text: 'tour.dashboard.attention_text',
        },
        {
            el: nav('dashboard-charts'),
            title: 'tour.dashboard.charts_title',
            text: 'tour.dashboard.charts_text',
        },
        {
            el: nav('dashboard-customize'),
            title: 'tour.dashboard.customize_title',
            text: 'tour.dashboard.customize_text',
        },
        // đang ở màn sắp xếp bố cục
        {
            el: nav('dashboard-first-row'),
            title: 'tour.dashboard.rows_title',
            text: 'tour.dashboard.rows_text',
        },
        {
            el: nav('dashboard-add-row'),
            title: 'tour.dashboard.add_row_title',
            text: 'tour.dashboard.add_row_text',
        },
        {
            el: nav('dashboard-zone-hidden'),
            title: 'tour.dashboard.hidden_title',
            text: 'tour.dashboard.hidden_text',
        },
        {
            el: nav('dashboard-zone-stats'),
            title: 'tour.dashboard.cards_title',
            text: 'tour.dashboard.cards_text',
        },
        {
            el: nav('account'),
            title: 'tour.dashboard.replay_title',
            text: 'tour.dashboard.replay_text',
        },
    ];
}

/** Tổng quan của một dự án, lần đầu vào dự án */
export function projectTour(): TourStep[] {
    const tab = (key: string) => nav(`projects.tab.${key}`);

    return [
        {
            // khối cao hơn màn hình: chỉ khoanh phần đầu, để hộp gợi ý không phải đè lên (LMS đã gặp)
            el: `${nav('project-info')} header`,
            title: 'tour.project.info_title',
            text: 'tour.project.info_text',
        },
        {
            el: `${nav('project-modules')} header`,
            title: 'tour.project.modules_title',
            text: 'tour.project.modules_text',
        },
        {
            el: `${nav('bug-defaults')} header`,
            title: 'tour.project.bug_defaults_title',
            text: 'tour.project.bug_defaults_text',
        },
        {
            el: tab('members'),
            alt: MENU,
            title: 'tour.project.members_title',
            text: 'tour.project.members_text',
        },
        {
            el: tab('tokens'),
            alt: MENU,
            title: 'tour.project.tokens_title',
            text: 'tour.project.tokens_text',
        },
        {
            el: tab('imports'),
            alt: MENU,
            title: 'tour.project.imports_title',
            text: 'tour.project.imports_text',
        },
        {
            el: [tab('requirements'), tab('test_cases')],
            alt: MENU,
            title: 'tour.project.assets_title',
            text: 'tour.project.assets_text',
        },
        {
            el: tab('tickets'),
            alt: MENU,
            title: 'tour.project.tickets_title',
            text: 'tour.project.tickets_text',
        },
        {
            el: [tab('plans'), tab('runs')],
            alt: MENU,
            title: 'tour.project.runs_title',
            text: 'tour.project.runs_text',
        },
        {
            el: [tab('automation'), tab('agents')],
            alt: MENU,
            title: 'tour.project.agents_title',
            text: 'tour.project.agents_text',
        },
        {
            el: tab('reports'),
            alt: MENU,
            title: 'tour.project.reports_title',
            text: 'tour.project.reports_text',
        },
    ];
}

/**
 * Trang có tour chung. Bước 1 khoanh tiêu đề, nói trang dùng làm gì (tour.page.<tên trang, / đổi thành .>); các bước sau
 * chỉ có khi trang có thành phần đó (bước không có phần tử tự bỏ qua).
 */
export const PAGES = [
    'projects/index',
    'guide',
    'guide-reference',
    'notifications',
    'audit/index',
    'admin/users',
    'admin/roles',
    'admin/backups',
    'admin/general',
    'admin/cleanup',
    'admin/background',
    'admin/notifications',
    'admin/sso',
    'settings/profile',
    'settings/security',
    'settings/appearance',
    'settings/notifications',
    'settings/tokens',
    'projects/tickets/board',
    'projects/tickets/backlog',
    'projects/tickets/list',
    'projects/tickets/show',
    'projects/requirements',
    'projects/notes',
    'projects/documents',
    'projects/changes',
    'projects/change-requests/index',
    'projects/change-requests/show',
    'projects/change-requests/edit',
    'projects/test-cases',
    'projects/plans/index',
    'projects/plans/show',
    'projects/plans/edit',
    'projects/plans/suites',
    'projects/plans/suite',
    'projects/plans/checklists',
    'projects/plans/checklist',
    'projects/plans/checklist-new',
    'projects/runs/index',
    'projects/runs/create',
    'projects/runs/show',
    'projects/automation/index',
    'projects/automation/cases',
    'projects/automation/history',
    'projects/automation/show',
    'projects/automation/report',
    'projects/automation/trace',
    'projects/automation/github',
    'projects/reports/traceability',
    'projects/reports/risk',
    'projects/reports/trends',
    'projects/reports/select',
    'projects/reports/compare',
    'projects/reports/bugs',
    'projects/agents/jobs',
    'projects/agents/job',
    'projects/agents/runners',
    'projects/agents/activity',
    'projects/chat',
    'projects/members',
    'projects/imports/index',
    'projects/imports/create',
    'projects/imports/show',
    'projects/tokens',
    'projects/integrations',
    'projects/trash',
] as const;

/** Tour chung của một trang: tiêu đề → nút chính → tìm, lọc → cây module → tuỳ chỉnh cột → bảng → xuất file */
function pageTour(component: string): TourStep[] {
    const name = component.replaceAll('/', '.').replaceAll('-', '_');

    return [
        {
            el: nav('page-title'),
            title: `tour.page.${name}.title`,
            text: `tour.page.${name}.text`,
        },
        {
            el: nav('page-action'),
            title: 'tour.common.action_title',
            text: 'tour.common.action_text',
        },
        {
            el: '.filterbar',
            title: 'tour.common.filters_title',
            text: 'tour.common.filters_text',
        },
        {
            el: '[data-test="tree"]',
            title: 'tour.common.tree_title',
            text: 'tour.common.tree_text',
        },
        {
            el: '[data-test="column-menu"]',
            title: 'tour.common.columns_title',
            text: 'tour.common.columns_text',
        },
        {
            el: '.table-wrap thead',
            title: 'tour.common.table_title',
            text: 'tour.common.table_text',
        },
        {
            el: '.table-wrap thead .sort',
            title: 'tour.common.sort_title',
            text: 'tour.common.sort_text',
        },
        {
            el: '[data-test="export"]',
            title: 'tour.common.export_title',
            text: 'tour.common.export_text',
        },
        // Chat AI
        {
            el: '[data-tour="chat-connect"]',
            title: 'tour.chat.connect_title',
            text: 'tour.chat.connect_text',
        },
        {
            el: '.chat-list',
            title: 'tour.chat.list_title',
            text: 'tour.chat.list_text',
        },
        {
            el: '[data-tour="chat-composer"]',
            title: 'tour.chat.composer_title',
            text: 'tour.chat.composer_text',
        },
        // Hướng dẫn kết nối → Gọi thử API (các khung của Scalar)
        {
            el: '.scalar-frame [data-scalar-sidebar-actions] button',
            title: 'tour.reference.search_title',
            text: 'tour.reference.search_text',
        },
        {
            el: '.scalar-frame .scalar-reference-intro-auth',
            title: 'tour.reference.token_title',
            text: 'tour.reference.token_text',
        },
        // Agent → Runner: tài khoản AI của dự án
        {
            el: '[data-tour="runner-mode"]',
            title: 'tour.runners.mode_title',
            text: 'tour.runners.mode_text',
        },
        // Thành viên dự án: mời qua email
        {
            el: '[data-tour="member-invite"]',
            title: 'tour.members.invite_title',
            text: 'tour.members.invite_text',
        },
        // Quản trị → Người dùng
        {
            el: '[data-tour="user-roles"]',
            title: 'tour.users.roles_title',
            text: 'tour.users.roles_text',
        },
        {
            el: '[data-tour="user-actions"]',
            title: 'tour.users.actions_title',
            text: 'tour.users.actions_text',
        },
        // Quản trị → Đăng nhập SSO
        {
            el: '[data-tour="sso-google"]',
            title: 'tour.sso.google_title',
            text: 'tour.sso.google_text',
        },
        {
            el: '[data-tour="sso-microsoft"]',
            title: 'tour.sso.microsoft_title',
            text: 'tour.sso.microsoft_text',
        },
        {
            el: '[data-tour="sso-github"]',
            title: 'tour.sso.github_title',
            text: 'tour.sso.github_text',
        },
        {
            el: '[data-tour="sso-gitlab"]',
            title: 'tour.sso.gitlab_title',
            text: 'tour.sso.gitlab_text',
        },
        {
            el: '[data-tour="sso-domains"]',
            title: 'tour.sso.domains_title',
            text: 'tour.sso.domains_text',
        },
        {
            el: '[data-tour="sso-recaptcha"]',
            title: 'tour.sso.recaptcha_title',
            text: 'tour.sso.recaptcha_text',
        },
        // Automation: report Allure của lần chạy
        {
            el: '[data-tour="automation-report"]',
            title: 'tour.automation.report_title',
            text: 'tour.automation.report_text',
        },
        {
            el: '[data-tour="automation-history"]',
            title: 'tour.automation.history_title',
            text: 'tour.automation.history_text',
        },
        {
            el: '[data-tour="automation-switch"]',
            title: 'tour.automation.switch_title',
            text: 'tour.automation.switch_text',
        },
        // Automation → Tự lấy từ GitHub
        {
            el: '[data-tour="github-connect"]',
            title: 'tour.github.connect_title',
            text: 'tour.github.connect_text',
        },
        {
            el: '[data-tour="github-status"]',
            title: 'tour.github.status_title',
            text: 'tour.github.status_text',
        },
        {
            el: '[data-tour="github-history"]',
            title: 'tour.github.history_title',
            text: 'tour.github.history_text',
        },
        // Kết nối: Jira, GitLab, GitHub
        {
            el: '[data-tour="integrations-trackers"]',
            title: 'tour.integrations.trackers_title',
            text: 'tour.integrations.trackers_text',
        },
        {
            el: '[data-tour="integrations-others"]',
            title: 'tour.integrations.others_title',
            text: 'tour.integrations.others_text',
        },
        {
            el: '[data-tour="ticket-people"]',
            title: 'tour.ticket.people_title',
            text: 'tour.ticket.people_text',
        },
        {
            el: '[data-tour="ticket-hide-done"]',
            title: 'tour.ticket.hide_done_title',
            text: 'tour.ticket.hide_done_text',
        },
        {
            el: '[data-tour="ticket-saved"]',
            title: 'tour.ticket.saved_title',
            text: 'tour.ticket.saved_text',
        },
        {
            el: '.kanban__col:not(.is-collapsed) .kanban__head',
            title: 'tour.ticket.column_title',
            text: 'tour.ticket.column_text',
        },
        {
            el: '.kcard',
            title: 'tour.ticket.card_title',
            text: 'tour.ticket.card_text',
        },
        {
            el: '[data-tour="ticket-quick"]',
            title: 'tour.ticket.quick_title',
            text: 'tour.ticket.quick_text',
        },
        {
            el: '[data-tour="ticket-types"]',
            title: 'tour.ticket.types_title',
            text: 'tour.ticket.types_text',
        },
        {
            el: '[data-tour="ticket-pick"]',
            title: 'tour.ticket.bulk_title',
            text: 'tour.ticket.bulk_text',
        },
        {
            el: '[data-tour="ticket-issues"]',
            title: 'tour.ticket.issues_title',
            text: 'tour.ticket.issues_text',
        },
        // Cài đặt giao diện
        {
            el: '[data-tour="text-weight"]',
            title: 'tour.appearance.weight_title',
            text: 'tour.appearance.weight_text',
        },
        {
            el: '[data-tour="list-habits"]',
            title: 'tour.appearance.lists_title',
            text: 'tour.appearance.lists_text',
        },
        // Quản trị → Cài đặt chung
        {
            el: '[data-tour="general-brand"]',
            title: 'admin.general.brand',
            text: 'tour.general.brand_text',
        },
        {
            el: '[data-tour="general-login"]',
            title: 'admin.general.login',
            text: 'tour.general.login_text',
        },
        {
            el: '[data-tour="general-look"]',
            title: 'admin.general.look',
            text: 'tour.general.look_text',
        },
        // Quản trị → Sao lưu dữ liệu
        {
            el: '[data-tour="backups-restore"]',
            title: 'tour.backups.restore_title',
            text: 'tour.backups.restore_text',
        },
        // Quản trị → Dọn dẹp dữ liệu
        {
            el: '[data-tour="cleanup-filters"]',
            title: 'tour.cleanup.filters_title',
            text: 'tour.cleanup.filters_text',
        },
        {
            el: '[data-tour="cleanup-groups"]',
            title: 'tour.cleanup.groups_title',
            text: 'tour.cleanup.groups_text',
        },
        {
            el: '[data-tour="cleanup-keep"]',
            title: 'tour.cleanup.keep_title',
            text: 'tour.cleanup.keep_text',
        },
        {
            el: '[data-tour="cleanup-demo"]',
            title: 'tour.cleanup.demo_title',
            text: 'tour.cleanup.demo_text',
        },
        {
            el: '[data-tour="cleanup-wipe"]',
            title: 'tour.cleanup.wipe_title',
            text: 'tour.cleanup.wipe_text',
        },
        // Quản trị → Nhật ký hoạt động
        {
            el: '[data-tour="audit-clear"]',
            title: 'tour.audit.clear_title',
            text: 'tour.audit.clear_text',
        },
        // Quản trị → Chạy nền
        {
            el: '[data-tour="background-mode"]',
            title: 'tour.background.mode_title',
            text: 'tour.background.mode_text',
        },
        {
            el: '[data-tour="background-tasks"]',
            title: 'tour.background.tasks_title',
            text: 'tour.background.tasks_text',
        },
        {
            el: '[data-tour="background-cron"]',
            title: 'tour.background.cron_title',
            text: 'tour.background.cron_text',
        },
        // Cài đặt → Bảo mật: tài khoản Google / GitHub đã nối
        {
            el: '[data-tour="sso-accounts"]',
            title: 'tour.sso.accounts_title',
            text: 'tour.sso.accounts_text',
        },
        // Quản trị → Kênh thông báo
        {
            el: '[data-tour="notify-mail"]',
            title: 'tour.notify.mail_title',
            text: 'tour.notify.mail_text',
        },
        // Cài đặt → Thông báo
        {
            el: '[data-tour="notify-channels"]',
            title: 'tour.notify.channels_title',
            text: 'tour.notify.channels_text',
        },
        {
            el: '[data-tour="notify-kinds"]',
            title: 'tour.notify.kinds_title',
            text: 'tour.notify.kinds_text',
        },
    ];
}

/** Tour của trang đang mở (theo tên trang Inertia); null = trang không có tour */
export function tourFor(
    component: string,
    isAdmin: boolean,
): { key: TourKey; steps: TourStep[] } | null {
    if (component === 'dashboard') {
        return { key: 'dashboard', steps: dashboardTour(isAdmin) };
    }

    if (component === 'projects/show') {
        return { key: 'project', steps: projectTour() };
    }

    return (PAGES as readonly string[]).includes(component)
        ? { key: component, steps: pageTour(component) }
        : null;
}
