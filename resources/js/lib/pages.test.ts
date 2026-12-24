import { describe, expect, it } from 'vite-plus/test';
import { findPages, projectPages } from '@/lib/pages';
import vi from '../../../lang/vi.json';

const t = (key: string) => (vi as Record<string, string>)[key] ?? key;
const all = {
    viewRequirements: true,
    viewTestCases: true,
    viewChats: true,
    viewAudit: true,
    update: true,
    tokens: true,
    manageRunners: true,
};
const crm = projectPages({ code: 'CRM', name: 'Perfex CRM' }, all, t);
const bk = projectPages({ code: 'BK', name: 'Đặt vé' }, all, t);
const urls = (q: string, pages = [...crm, ...bk]) =>
    findPages(q, pages).pages.map((p) => p.url);

describe('projectPages', () => {
    it('lists every page once', () => {
        const list = crm.map((p) => p.url);
        expect(new Set(list).size).toBe(list.length);
        expect(list).toContain('/projects/CRM/reports/bugs');
        expect(list).toContain('/projects/CRM/jobs/runners');
    });

    it('leaves out pages the user cannot open', () => {
        const none = Object.fromEntries(
            Object.keys(all).map((k) => [k, false]),
        ) as typeof all;
        const list = projectPages({ code: 'CRM', name: '' }, none, t);
        expect(list.map((p) => p.url)).toEqual([
            '/projects/CRM',
            '/projects/CRM/tickets',
            '/projects/CRM/tickets/backlog',
            '/projects/CRM/tickets/list',
            '/projects/CRM/members',
            '/projects/CRM/imports',
            '/projects/CRM/trash',
        ]);
    });
});

describe('findPages', () => {
    it('puts the page with that exact name first, in every project', () => {
        expect(urls('Test case').slice(0, 2)).toEqual([
            '/projects/CRM/test-cases',
            '/projects/BK/test-cases',
        ]);
    });

    it('takes the project into account', () => {
        expect(urls('bk test case')[0]).toBe('/projects/BK/test-cases');
        expect(urls('dat ve kanban')).toEqual(['/projects/BK/tickets']);
    });

    it('finds a page by its section, without accents', () => {
        expect(urls('bao cao truy vet')[0]).toBe('/projects/CRM/reports');
        expect(urls('Báo cáo')[0]).toBe('/projects/CRM/reports');
        expect(urls('Ticket')[0]).toBe('/projects/CRM/tickets');
    });

    it('tells a page name from a project name', () => {
        expect(findPages('crm', crm).named).toBe(false);
        expect(findPages('runner', crm).named).toBe(true);
        expect(urls('khong co trang nay')).toEqual([]);
    });
});
