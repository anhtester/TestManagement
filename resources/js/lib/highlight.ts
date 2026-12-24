import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import css from 'highlight.js/lib/languages/css';
import diff from 'highlight.js/lib/languages/diff';
import http from 'highlight.js/lib/languages/http';
import ini from 'highlight.js/lib/languages/ini';
import java from 'highlight.js/lib/languages/java';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import php from 'highlight.js/lib/languages/php';
import python from 'highlight.js/lib/languages/python';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import yaml from 'highlight.js/lib/languages/yaml';

// chỉ các ngôn ngữ hay gặp trong tài liệu, ticket, bug; thư viện tự nhận tên khác: sh, js, ts, html, toml, yml…
Object.entries({
    bash,
    css,
    diff,
    http,
    ini,
    java,
    javascript,
    json,
    php,
    python,
    sql,
    typescript,
    xml,
    yaml,
}).forEach(([name, language]) => hljs.registerLanguage(name, language));
hljs.registerAliases(['env', 'dotenv', 'php.ini'], { languageName: 'ini' });

/**
 * Tô màu mã, trả về HTML đã escape (màu ở .hljs-* của UI Kit).
 * null khi không ghi ngôn ngữ hoặc ngôn ngữ lạ: để chữ thường, không đoán vì hay đoán sai.
 */
export function highlight(
    code: string,
    language: string | undefined,
): string | null {
    return language && hljs.getLanguage(language)
        ? hljs.highlight(code, { language, ignoreIllegals: true }).value
        : null;
}

/** Tên hiện ở đầu khung mã; giống LABELS trong app/Support/Guide.php */
export function languageLabel(language: string): string {
    return (
        { bash: 'Bash', env: '.env', ini: '.env', 'php.ini': 'php.ini' }[
            language
        ] ?? language.toUpperCase()
    );
}

const ENTITIES: Record<string, string> = {
    '&lt;': '<',
    '&gt;': '>',
    '&quot;': '"',
    '&#039;': "'",
    '&amp;': '&',
};

/** Tô màu mọi khối mã có ghi ngôn ngữ trong HTML do server dựng từ Markdown */
export function highlightHtml(html: string): string {
    return html.replace(
        /<code class="language-([\w-]+)">([\s\S]*?)<\/code>/g,
        (block, language: string, body: string) => {
            const done = highlight(
                body.replace(
                    /&(?:lt|gt|quot|#039|amp);/g,
                    (entity) => ENTITIES[entity],
                ),
                language,
            );

            return done === null ? block : `<code class="hljs">${done}</code>`;
        },
    );
}
