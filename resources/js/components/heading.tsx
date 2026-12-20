/**
 * Đầu trang (.page-head của UI Kit) hoặc đầu mục nhỏ (variant small).
 * title / description đã dịch sẵn; action là nút ở bên phải (tối đa một nút cam mỗi màn hình).
 */
export default function Heading({
    title,
    description,
    variant = 'default',
    action,
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
    action?: React.ReactNode;
}) {
    if (variant === 'small') {
        return (
            <header className="grid gap-1">
                <h3>{title}</h3>
                {description && <p className="muted">{description}</p>}
            </header>
        );
    }

    return (
        <header className="page-head mb-6">
            <div>
                <div className="page-head__title">
                    <h1>{title}</h1>
                </div>
                {description && <p className="page-head__sub">{description}</p>}
            </div>
            {action}
        </header>
    );
}
