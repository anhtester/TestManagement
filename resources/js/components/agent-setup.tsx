import { useState } from 'react';
import CodeText from '@/components/code-text';
import CopyBox from '@/components/copy-box';
import { useT } from '@/lib/i18n';

/** Các agent có hướng dẫn kết nối MCP; value trùng với nhãn agent của token */
export const AGENTS = [
    ['claude-code', 'Claude Code'],
    ['codex', 'Codex'],
    ['antigravity', 'Antigravity'],
] as const;

type Agent = (typeof AGENTS)[number][0];

const NAME = 'testmanagement';

const LANGUAGES: Record<Agent, string> = {
    'claude-code': 'bash',
    codex: 'toml',
    antigravity: 'json',
};

/** Cấu hình theo tài liệu chính thức của từng agent (docs/MCP.md) */
function snippet(agent: Agent, url: string, token: string): string {
    switch (agent) {
        case 'claude-code':
            return `claude mcp add --transport http ${NAME} ${url} --header "Authorization: Bearer ${token}"`;
        case 'codex':
            return `[mcp_servers.${NAME}]\nurl = "${url}"\nbearer_token_env_var = "TM_TOKEN"`;
        case 'antigravity':
            return JSON.stringify(
                {
                    mcpServers: {
                        [NAME]: {
                            serverUrl: url,
                            headers: { Authorization: `Bearer ${token}` },
                        },
                    },
                },
                null,
                2,
            );
    }
}

/** Cách nối một AI agent vào MCP của hệ thống. Có token thì điền sẵn, chưa có thì để chỗ trống <TOKEN>. */
export default function AgentSetup({
    url,
    agent,
    token = '<TOKEN>',
}: {
    url: string;
    /** Cố định một agent; bỏ trống thì cho chọn */
    agent?: string;
    token?: string;
}) {
    const t = useT();
    const [picked, setPicked] = useState<Agent>('claude-code');
    const fixed = AGENTS.find(([value]) => value === agent)?.[0];
    const current = fixed ?? picked;

    return (
        <div className="grid gap-4" data-test="agent-setup">
            {!fixed && (
                <div
                    className="seg justify-self-start"
                    role="group"
                    aria-label={t('tokens.agent')}
                >
                    {AGENTS.map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={current === value}
                            onClick={() => setPicked(value)}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            )}
            <p>
                <CodeText text={t(`tokens.setup.${current}`)} />
            </p>
            <CopyBox
                text={snippet(current, url, token)}
                language={LANGUAGES[current]}
            />
        </div>
    );
}
