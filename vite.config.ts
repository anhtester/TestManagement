import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            // Font theo UI Kit (design/ui-kit/tokens.css). Tải về lúc build và phục vụ ngay từ app,
            // không gọi Google Fonts lúc chạy (CSP, máy chủ không ra Internet).
            // Mặc định thư viện chỉ tải 'latin': thiếu 'vietnamese' thì ư, ơ, ệ, ạ… rơi về font hệ điều hành.
            fonts: [
                bunny('Inter', {
                    weights: [400, 500, 600, 700, 800],
                    subsets: ['latin', 'vietnamese'],
                }),
                bunny('JetBrains Mono', {
                    weights: [400, 500],
                    subsets: ['latin', 'vietnamese'],
                }),
            ],
        }),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
            // Không hỏi database kiểu cột: MySQL tắt thì mỗi tham số route chờ kết nối 2 giây
            skipDatabase: true,
        }),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            // UI Kit, mockup, công cụ dò giao diện, tài liệu: không phải mã app
            'design/**',
            'tools/**',
            'docs/**',
            'vendor/**',
            'node_modules/**',
            'public/**',
            'resources/trace-viewer/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            // tài liệu, memory, UI Kit, mockup, trang lộ trình: viết tay, không để công cụ định dạng lại
            '*.md',
            '.claude/**',
            'docs/**',
            'design/**',
            'tools/**',
            'lang/**',
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            'resources/trace-viewer/**',
            'public/trace-viewer/**',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
