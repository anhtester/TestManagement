import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { createDrafts, createSender, onSaved, sentFrom } from '@/lib/draft';

type Fire = { detail: Record<string, unknown> };
const on = vi.hoisted(() => new Map<string, Set<(event: Fire) => void>>());

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, run: (event: Fire) => void) => {
            on.set(name, (on.get(name) ?? new Set()).add(run));

            return () => on.get(name)?.delete(run);
        },
    },
}));

const fire = (name: string, detail: Record<string, unknown>) =>
    on.get(name)?.forEach((run) => run({ detail }));

/** Môi trường test không có DOM: chỉ dựng đủ những gì draft.ts hỏi tới */
class Node {
    isConnected = true;
    textContent = '';
    private readonly kind: 'form' | 'box' | 'ask' | 'field';
    private readonly parent: Node | null;
    private readonly children: Node[] = [];

    constructor(kind: Node['kind'], parent: Node | null = null) {
        this.kind = kind;
        this.parent = parent;
        parent?.children.push(this);
    }

    contains(other: Node | null): boolean {
        for (let at = other; at; at = at.parent) {
            if (at === this) {
                return true;
            }
        }

        return false;
    }

    closest(): Node | null {
        return this.kind === 'box' || this.kind === 'ask'
            ? this
            : (this.parent?.closest() ?? null);
    }

    matches(): boolean {
        return this.kind === 'ask';
    }

    querySelector(): Node | null {
        return this.children.find((c) => c.kind === 'form') ?? null;
    }

    querySelectorAll(): Node[] {
        return this.children.filter((c) => c.kind === 'field');
    }

    getAttribute(): null {
        return null;
    }
}

const el = (node: Node) => node as unknown as HTMLFormElement;

/** Form có một ô đã gõ text sau khi chạm vào */
function typed(drafts: ReturnType<typeof createDrafts>, text: string) {
    const form = new Node('form');
    const field = new Node('field', form);
    drafts.touch(el(form));
    field.textContent = text;

    return { form, field };
}

beforeEach(() => {
    vi.stubGlobal('HTMLInputElement', class {});
    vi.stubGlobal('HTMLTextAreaElement', class {});
    vi.stubGlobal('Element', Node);
    vi.stubGlobal('document', { addEventListener: () => undefined });
    on.clear();
});
afterEach(() => vi.unstubAllGlobals());

describe('nơi vừa gửi lệnh ghi', () => {
    it('form được gửi là form vừa phát submit, kể cả khi phải xác nhận ở hộp hỏi lại', () => {
        const sender = createSender();
        const form = new Node('form');
        sender.submit(el(form));
        sender.touch(el(new Node('field', new Node('ask'))));

        expect(sentFrom(sender.now(), el(form))).toBe(true);
    });

    it('bấm chỗ khác rồi mới ghi thì không phải của form đó', () => {
        const sender = createSender();
        const form = new Node('form');
        sender.submit(el(form));
        sender.touch(el(new Node('field')));

        expect(sentFrom(sender.now(), el(form))).toBe(false);
    });

    it('lưu ở hộp con thì hộp cha không được coi là đã lưu', () => {
        const sender = createSender();
        const parent = new Node('box');
        new Node('form', parent);
        const child = new Node('box');
        const form = new Node('form', child);
        sender.submit(el(form));

        expect(sentFrom(sender.now(), el(child))).toBe(true);
        expect(sentFrom(sender.now(), el(parent))).toBe(false);
    });

    it('hộp không có form thì nút bấm trong hộp là của hộp; hộp có form thì phải gửi form', () => {
        const sender = createSender();
        const plain = new Node('box');
        sender.touch(el(new Node('field', plain)));
        expect(sentFrom(sender.now(), el(plain))).toBe(true);

        const withForm = new Node('box');
        new Node('form', withForm);
        sender.touch(el(new Node('field', withForm)));
        expect(sentFrom(sender.now(), el(withForm))).toBe(false);
    });

    it('gửi xong rồi thì lệnh sau trong cùng form không còn là gửi form', () => {
        const sender = createSender();
        const form = new Node('form');
        sender.submit(el(form));
        sender.done(sender.now());

        expect(sentFrom(sender.now(), el(form))).toBe(false);
    });
});

describe('mốc của các form trên trang', () => {
    it('lưu chỗ khác: comment viết dở vẫn là chưa lưu', () => {
        const drafts = createDrafts();
        const comment = typed(drafts, 'đang viết dở');
        drafts.refresh();
        drafts.saved({ form: null, box: null });
        drafts.touch(el(comment.form));

        expect(drafts.dirty()).toBe(comment.form);
    });

    it('lưu chính form đó thì không hỏi nữa, form kia vẫn hỏi', () => {
        const drafts = createDrafts();
        const info = typed(drafts, 'tên mới');
        const other = typed(drafts, 'chưa lưu');
        drafts.saved({ form: el(info.form), box: null });

        expect(drafts.dirty()).toBe(other.form);
        other.form.isConnected = false;
        expect(drafts.dirty()).toBeNull();
    });

    it('form chưa ai sửa được vẽ lại theo dữ liệu mới thì không hỏi nhầm', () => {
        const drafts = createDrafts();
        const { field } = typed(drafts, '');
        drafts.refresh();
        field.textContent = 'giá trị server vừa gửi';

        expect(drafts.dirty()).toBeNull();
    });
});

describe('onSaved', () => {
    it('chỉ báo khi đúng lệnh ghi đó thành công, không tính lượt tự tải lại xen vào', () => {
        const done = vi.fn();
        const stop = onSaved(done);
        fire('start', { visit: { id: 'a', method: 'patch' } });
        fire('start', { visit: { id: 'b', method: 'get' } });
        fire('success', { visitId: 'b' });
        expect(done).not.toHaveBeenCalled();

        fire('success', { visitId: 'a' });
        fire('finish', { visit: { id: 'a', method: 'patch' } });
        fire('success', { visitId: 'a' });
        expect(done).toHaveBeenCalledTimes(1);
        stop();
    });

    it('server báo lỗi thì không coi là đã lưu', () => {
        const done = vi.fn();
        onSaved(done);
        fire('start', { visit: { id: 'a', method: 'post' } });
        fire('finish', { visit: { id: 'a', method: 'post' } });
        expect(done).not.toHaveBeenCalled();
    });
});
