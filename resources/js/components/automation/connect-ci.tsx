import { Cable } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import CopyBox from '@/components/copy-box';
import GuideLink from '@/components/guide-link';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useT } from '@/lib/i18n';

const TOOLS = {
    playwright: {
        label: 'Playwright',
        make: 'npx playwright test --reporter=json > results.json',
        file: 'results.json',
    },
    junit: {
        label: 'JUnit XML',
        make: 'zip -qj results.zip target/surefire-reports/TEST-*.xml',
        file: 'results.zip',
    },
    allure: {
        label: 'Allure',
        make: "zip -qr results.zip allure-results -i '*-result.json'",
        file: 'results.zip',
    },
} as const;

type Tool = keyof typeof TOOLS;

/** Gửi thêm report Allure một file HTML: xin link, rồi tải lên từng khúc 1 MB */
const reportSteps = (endpoint: string) => [
    'npx allure-commandline generate --single-file allure-results -o allure-one --clean',
    'REPORT=allure-one/index.html; SIZE=$(wc -c < $REPORT)',
    `RUN=$(jq -r .data.run sent.json)`,
    `URL=$(curl -fsS -X POST ${endpoint}/$RUN/report \\`,
    '  -H "Authorization: Bearer $TM_TOKEN" -H "Accept: application/json" -d "size=$SIZE" | jq -r .data.url)',
    'for ((AT = 0; AT < SIZE; AT += 1048576)); do',
    '  tail -c +$((AT + 1)) $REPORT | head -c 1048576 | curl -fsS -T - "$URL&offset=$AT"',
    'done',
];

/** Lệnh gửi kết quả từ CI, chép là chạy được; token lấy ở tab API */
export default function ConnectCi({
    endpoint,
    github,
}: {
    endpoint: string;
    /** Trang tự lấy kết quả từ GitHub Actions: khỏi thêm lệnh nào vào CI */
    github: string;
}) {
    const t = useT();
    const [tool, setTool] = useState<Tool>('playwright');
    const { make, file } = TOOLS[tool];
    const command = [
        make,
        '',
        `curl --fail-with-body -X POST ${endpoint} \\`,
        '  -H "Authorization: Bearer $TM_TOKEN" -H "Accept: application/json" \\',
        `  -F "file=@${file}" \\`,
        '  -F "run_id=$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT" \\',
        '  -F "branch=$GITHUB_REF_NAME" -F "commit=$GITHUB_SHA" \\',
        '  -F "ci_url=$GITHUB_SERVER_URL/$GITHUB_REPOSITORY/actions/runs/$GITHUB_RUN_ID"' +
            (tool === 'allure' ? ' -o sent.json' : ''),
        ...(tool === 'allure' ? ['', ...reportSteps(endpoint)] : []),
    ].join('\n');

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline" data-test="connect-ci">
                    <Cable />
                    {t('automation.connect')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-3xl">
                <DialogTitle>{t('automation.connect')}</DialogTitle>
                <DialogDescription>
                    <CodeText text={t('automation.connect_help')} />
                </DialogDescription>
                <div className="grid min-w-0 gap-4">
                    <p className="callout callout-blue">
                        <span>
                            {t('automation.github.hint')}{' '}
                            <TextLink href={github}>
                                {t('automation.github.tab')}
                            </TextLink>
                        </span>
                    </p>
                    <div
                        className="seg justify-self-start"
                        role="group"
                        aria-label={t('automation.format')}
                    >
                        {(Object.keys(TOOLS) as Tool[]).map((name) => (
                            <button
                                key={name}
                                type="button"
                                aria-pressed={tool === name}
                                onClick={() => setTool(name)}
                            >
                                {TOOLS[name].label}
                            </button>
                        ))}
                    </div>
                    <CopyBox text={command} language="bash" test="ci-command" />
                    <p className="muted">
                        <CodeText text={t('automation.connect_note')} />
                    </p>
                    <GuideLink guide="api" />
                </div>
            </DialogContent>
        </Dialog>
    );
}
