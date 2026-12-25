import { Form, Head, router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, CircleX, RefreshCw } from 'lucide-react';
import CodeText from '@/components/code-text';
import CopyBox from '@/components/copy-box';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { minLength } from '@/lib/password';

type Check = { key: string; ok: boolean; value: string; required: boolean };

type Props = {
    checks: Check[];
    /** PHP nhận file nhỏ hơn mức hệ thống dùng: file cần sửa và các dòng cần có */
    phpIni: { file: string | null; lines: string } | null;
    ready: boolean;
    /** Cài bằng install.bat trên Windows: cơ sở dữ liệu đã có, chỉ tạo Admin */
    local: boolean;
    /** Luật mật khẩu của server: "minlength: 12; required: lower; …" */
    passwordRules: string;
    defaults: {
        app_url: string;
        db_host: string;
        db_port: number;
        mail_port: number;
    };
};

/** Tên dòng kiểm tra: php, ext:zip, writable:storage, argon2id, ini:upload_max_filesize */
function checkLabel(t: ReturnType<typeof useT>, c: Check): string {
    const [kind, name] = c.key.split(':');

    switch (kind) {
        case 'php':
            return t('install.check.php', { version: c.value });
        case 'ext':
            return t('install.check.ext', { name: `\`${name}\`` });
        case 'writable':
            return t('install.check.writable', { path: `\`${name}\`` });
        case 'ini':
            return t(`install.check.${name}`, { size: c.value });
        default:
            return t('install.check.argon2id');
    }
}

function Field({
    id,
    label,
    error,
    help,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    help?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="field content-start">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {help && (
                <p id={`${id}-help`} className="help">
                    <CodeText text={help} />
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}

/** Trình cài đặt web cho cPanel: kiểm tra máy chủ, CSDL MySQL, tài khoản Admin, email (tuỳ chọn) */
export default function Install({
    checks,
    phpIni,
    ready,
    local,
    passwordRules,
    defaults,
}: Props) {
    const t = useT();
    const failed = checks.filter((c) => !c.ok);

    return (
        <>
            <Head title={t('install.head')} />

            <section
                className="mb-8 grid gap-3"
                aria-labelledby="install-checks"
            >
                <h2 id="install-checks">{t('install.checks_title')}</h2>
                <ul className="grid gap-2">
                    {checks.map((c) => (
                        <li key={c.key} className="flex items-start gap-3">
                            {c.ok ? (
                                <CircleCheck
                                    aria-hidden="true"
                                    className="mt-1 size-[var(--icon-md)] shrink-0 text-[var(--pass)]"
                                />
                            ) : c.required ? (
                                <CircleX
                                    aria-hidden="true"
                                    className="mt-1 size-[var(--icon-md)] shrink-0 text-[var(--fail)]"
                                />
                            ) : (
                                <CircleAlert
                                    aria-hidden="true"
                                    className="mt-1 size-[var(--icon-md)] shrink-0 text-[var(--block)]"
                                />
                            )}
                            <span className="min-w-0 flex-1">
                                <CodeText text={checkLabel(t, c)} />
                            </span>
                            <span
                                className={`pill ${c.ok ? 'pill-green' : c.required ? 'pill-red' : 'pill-amber'}`}
                            >
                                {t(
                                    c.ok
                                        ? 'install.ok'
                                        : c.required
                                          ? 'install.missing'
                                          : 'install.low',
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
                {phpIni && (
                    <div
                        className="callout callout-amber grid gap-3"
                        data-test="php-ini"
                    >
                        <p>
                            <CodeText
                                text={t(
                                    local
                                        ? 'install.php_ini_local'
                                        : phpIni.file
                                          ? 'install.php_ini'
                                          : 'install.php_ini_unknown',
                                    { file: phpIni.file ?? '' },
                                )}
                            />
                        </p>
                        <CopyBox text={phpIni.lines} language="php.ini" />
                        <div className="form-actions">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-test="recheck"
                                onClick={() => router.reload()}
                            >
                                <RefreshCw />
                                {t('install.recheck')}
                            </Button>
                        </div>
                    </div>
                )}
                {failed.some((c) => c.required) && (
                    <p className="callout callout-red" role="alert">
                        {t('install.not_ready')}
                    </p>
                )}
            </section>

            <Form
                noValidate
                action="/install"
                method="post"
                className="grid gap-8"
                resetOnError={['admin_password', 'admin_password_confirmation']}
            >
                {({ processing, errors }) => (
                    <>
                        <fieldset
                            disabled={!ready || processing}
                            className="grid gap-8"
                        >
                            {local ? (
                                <div className="grid gap-2">
                                    <p className="callout callout-blue">
                                        {t('install.local_note')}
                                    </p>
                                    <InputError
                                        message={
                                            errors.db_host ?? errors.db_database
                                        }
                                    />
                                </div>
                            ) : (
                                <>
                                    <section className="grid gap-4">
                                        <h2>{t('install.app_title')}</h2>
                                        <Field
                                            id="app_url"
                                            label={t('install.app_url')}
                                            error={errors.app_url}
                                            help={t('install.app_url_help')}
                                        >
                                            <Input
                                                id="app_url"
                                                type="url"
                                                required
                                                name="app_url"
                                                defaultValue={defaults.app_url}
                                                aria-describedby="app_url-help"
                                                aria-invalid={
                                                    errors.app_url
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                    </section>

                                    <section className="grid gap-4">
                                        <div className="grid gap-1">
                                            <h2>{t('install.db_title')}</h2>
                                            <p className="muted">
                                                <CodeText
                                                    text={t(
                                                        'install.db_description',
                                                    )}
                                                />
                                            </p>
                                        </div>
                                        <div className="grid gap-4 sm:grid-cols-[1fr_9rem]">
                                            <Field
                                                id="db_host"
                                                label={t('install.db_host')}
                                                error={errors.db_host}
                                            >
                                                <Input
                                                    id="db_host"
                                                    required
                                                    name="db_host"
                                                    defaultValue={
                                                        defaults.db_host
                                                    }
                                                    aria-invalid={
                                                        errors.db_host
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                id="db_port"
                                                label={t('install.db_port')}
                                                error={errors.db_port}
                                            >
                                                <Input
                                                    id="db_port"
                                                    required
                                                    data-range="1-65535"
                                                    name="db_port"
                                                    inputMode="numeric"
                                                    defaultValue={
                                                        defaults.db_port
                                                    }
                                                    aria-invalid={
                                                        errors.db_port
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                            </Field>
                                        </div>
                                        <Field
                                            id="db_database"
                                            label={t('install.db_database')}
                                            error={errors.db_database}
                                            help={t('install.db_database_help')}
                                        >
                                            <Input
                                                id="db_database"
                                                required
                                                name="db_database"
                                                placeholder="cpaneluser_tm"
                                                aria-describedby="db_database-help"
                                                aria-invalid={
                                                    errors.db_database
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <Field
                                                id="db_username"
                                                label={t('install.db_username')}
                                                error={errors.db_username}
                                            >
                                                <Input
                                                    id="db_username"
                                                    required
                                                    name="db_username"
                                                    autoComplete="off"
                                                    aria-invalid={
                                                        errors.db_username
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                id="db_password"
                                                label={t('install.db_password')}
                                                error={errors.db_password}
                                            >
                                                <PasswordInput
                                                    id="db_password"
                                                    name="db_password"
                                                    autoComplete="new-password"
                                                    aria-invalid={
                                                        errors.db_password
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    </section>
                                </>
                            )}

                            <section className="grid gap-4">
                                <div className="grid gap-1">
                                    <h2>{t('install.admin_title')}</h2>
                                    <p className="muted">
                                        {t('install.admin_description')}
                                    </p>
                                </div>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        id="admin_name"
                                        label={t('install.admin_name')}
                                        error={errors.admin_name}
                                    >
                                        <Input
                                            id="admin_name"
                                            required
                                            name="admin_name"
                                            autoComplete="name"
                                            aria-invalid={
                                                errors.admin_name
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="admin_email"
                                        label={t('auth.email')}
                                        error={errors.admin_email}
                                    >
                                        <Input
                                            id="admin_email"
                                            required
                                            name="admin_email"
                                            type="email"
                                            autoComplete="email"
                                            placeholder="admin@congty.vn"
                                            aria-invalid={
                                                errors.admin_email
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="admin_password"
                                        label={t('auth.password')}
                                        error={errors.admin_password}
                                        help={t('password.hint', {
                                            min: minLength(passwordRules),
                                        })}
                                    >
                                        <PasswordInput
                                            id="admin_password"
                                            required
                                            passwordrules={passwordRules}
                                            aria-describedby="admin_password-help"
                                            name="admin_password"
                                            autoComplete="new-password"
                                            aria-invalid={
                                                errors.admin_password
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="admin_password_confirmation"
                                        label={t(
                                            'install.admin_password_confirmation',
                                        )}
                                    >
                                        <PasswordInput
                                            id="admin_password_confirmation"
                                            required
                                            name="admin_password_confirmation"
                                            autoComplete="new-password"
                                        />
                                    </Field>
                                </div>
                            </section>

                            <label className="flex items-start gap-3">
                                <Checkbox
                                    name="demo"
                                    value="1"
                                    className="mt-0.5"
                                    data-test="install-demo"
                                />
                                <span className="grid gap-1">
                                    <strong>{t('install.demo')}</strong>
                                    <span className="muted">
                                        {t('install.demo_help')}
                                    </span>
                                </span>
                            </label>

                            {!local && (
                                <section className="grid gap-4">
                                    <div className="grid gap-1">
                                        <h2>{t('install.mail_title')}</h2>
                                        <p className="muted">
                                            {t('install.mail_description')}
                                        </p>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-[1fr_9rem]">
                                        <Field
                                            id="mail_host"
                                            label={t('install.mail_host')}
                                            error={errors.mail_host}
                                        >
                                            <Input
                                                id="mail_host"
                                                name="mail_host"
                                                placeholder="mail.congty.vn"
                                                aria-invalid={
                                                    errors.mail_host
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            id="mail_port"
                                            label={t('install.db_port')}
                                            error={errors.mail_port}
                                        >
                                            <Input
                                                id="mail_port"
                                                data-range="1-65535"
                                                name="mail_port"
                                                inputMode="numeric"
                                                defaultValue={
                                                    defaults.mail_port
                                                }
                                                aria-invalid={
                                                    errors.mail_port
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            id="mail_username"
                                            label={t('install.mail_username')}
                                            error={errors.mail_username}
                                        >
                                            <Input
                                                id="mail_username"
                                                name="mail_username"
                                                autoComplete="off"
                                            />
                                        </Field>
                                        <Field
                                            id="mail_password"
                                            label={t('install.db_password')}
                                            error={errors.mail_password}
                                        >
                                            <PasswordInput
                                                id="mail_password"
                                                name="mail_password"
                                                autoComplete="new-password"
                                            />
                                        </Field>
                                        <Field
                                            id="mail_from"
                                            label={t('install.mail_from')}
                                            error={errors.mail_from}
                                        >
                                            <Input
                                                id="mail_from"
                                                name="mail_from"
                                                type="email"
                                                placeholder="no-reply@congty.vn"
                                                aria-invalid={
                                                    errors.mail_from
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                    </div>
                                </section>
                            )}
                        </fieldset>

                        <div className="form-actions">
                            <Button
                                type="submit"
                                size="lg"
                                disabled={!ready || processing}
                                data-test="install-button"
                            >
                                {processing && <Spinner />}
                                {t(
                                    processing
                                        ? 'install.installing'
                                        : 'install.submit',
                                )}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Install.layout = {
    title: 'install.title',
    description: 'install.description',
    wide: true,
};
