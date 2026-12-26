type Handler = (event: PopStateEvent) => void;

let handler: Handler | null = null;

/** components/leave-guard.tsx đặt việc cần làm khi người dùng bấm Back / Forward */
export function onBack(next: Handler): () => void {
    handler = next;

    return () => {
        if (handler === next) {
            handler = null;
        }
    };
}

/**
 * Gọi trước createInertiaApp: trình duyệt chạy các bộ nghe của window theo thứ tự đăng ký (capture không đổi được thứ tự),
 * đăng ký sau thì Inertia đã đổi trang, mất form trước khi kịp hỏi.
 */
export function installBackGuard(): void {
    window.addEventListener('popstate', (event) => handler?.(event));
}
