/** Logo GitLab (tanuki), màu thương hiệu */
export function GitLabLogo({ className = 'sso-logo' }: { className?: string }) {
    return (
        <svg viewBox="0 0 24 24" aria-hidden="true" className={className}>
            <path
                fill="#E24329"
                d="m23.6 9.6-.03-.09-3.26-8.5a.85.85 0 0 0-.84-.53.87.87 0 0 0-.79.64l-2.2 6.74H7.55L5.35 1.12a.87.87 0 0 0-1.63-.1L.45 9.5l-.03.1a6.05 6.05 0 0 0 2 6.99l.02.01.03.02 4.97 3.72 2.46 1.86 1.5 1.13a1 1 0 0 0 1.22 0l1.5-1.13 2.46-1.86 5-3.74h.01a6.06 6.06 0 0 0 2.01-7z"
            />
            <path
                fill="#FC6D26"
                d="m23.6 9.6-.03-.09a11 11 0 0 0-4.39 1.97L12 16.9l4.58 3.45 5-3.74h.01a6.06 6.06 0 0 0 2.01-7z"
            />
            <path
                fill="#FCA326"
                d="m7.44 20.34 2.46 1.86 1.5 1.13a1 1 0 0 0 1.22 0l1.5-1.13 2.46-1.86L12 16.9z"
            />
            <path
                fill="#FC6D26"
                d="M4.83 11.48A11 11 0 0 0 .44 9.5l-.03.1a6.05 6.05 0 0 0 2 6.99l.02.01.03.02 4.97 3.72L12 16.89z"
            />
        </svg>
    );
}

/** Logo Jira, xanh Atlassian */
export function JiraLogo({ className = 'sso-logo' }: { className?: string }) {
    return (
        <svg viewBox="0 0 24 24" aria-hidden="true" className={className}>
            <path
                fill="#2684FF"
                d="M23.3 11.28 13 1l-1-1-7.76 7.75-3.54 3.54a1 1 0 0 0 0 1.42l7.08 7.08L12 24l7.75-7.75.12-.12 3.43-3.43a1 1 0 0 0 0-1.42zM12 15.54 8.46 12 12 8.46 15.54 12z"
            />
        </svg>
    );
}
