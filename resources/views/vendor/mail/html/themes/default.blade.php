@php($c = fn (string $name) => \App\Notify\MailLook::color($name))
/* Màu theo người nhận, xem App\Notify\MailLook. Cỡ chữ: nội dung 18px, tiêu đề 26px, chữ phụ 16px. */
body, table, td, p, a, h1, h2, h3, span { font-family: Inter, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; }
body { width: 100% !important; margin: 0; padding: 0; background-color: #EEF3FA; color: #334155; -webkit-text-size-adjust: none; }
a { color: {{ $c('accent') }}; text-decoration: none; }
img { border: 0; }
.wrapper { width: 100%; margin: 0; padding: 0; background-color: #EEF3FA; }
.wrapper-cell { padding: 36px 16px 44px; }
.card { width: 600px; margin: 0 auto; }
.brand { padding: 0 4px 22px; text-align: left; }
.brand-link { color: #0F172A; font-size: 22px; font-weight: 700; line-height: 40px; text-decoration: none; }
.brand-logo { display: inline-block; vertical-align: middle; }
.brand-mark { display: inline-block; width: 40px; height: 40px; border-radius: 11px; background-color: {{ $c('sel-1') }}; color: #FFFFFF; font-size: 24px; line-height: 40px; text-align: center; vertical-align: middle; }
.brand-name { display: inline-block; margin-left: 10px; color: #0F172A; font-size: 22px; font-weight: 700; line-height: 40px; vertical-align: middle; }
.hero { padding: 34px 40px; border-radius: 16px 16px 0 0; background-color: {{ $c('sel-1') }}; background-image: linear-gradient(135deg, {{ $c('sel-1') }}, {{ $c('sel-2') }}); text-align: left; }
.hero-title { margin: 0; color: #FFFFFF; font-size: 26px; font-weight: 700; line-height: 36px; text-align: left; word-break: break-word; }
.content-cell { padding: 34px 40px 36px; border: 1px solid #DCE5F1; border-top: 0; border-radius: 0 0 16px 16px; background-color: #FFFFFF; }
.content-cell--top { border-top: 1px solid #DCE5F1; border-radius: 16px; }
h1, h2, h3 { margin: 0 0 14px; color: #0F172A; font-weight: 700; text-align: left; }
h1 { font-size: 26px; line-height: 36px; }
h2 { font-size: 22px; line-height: 30px; }
h3 { font-size: 20px; line-height: 28px; }
p { margin: 0 0 18px; color: #334155; font-size: 18px; line-height: 29px; text-align: left; word-break: break-word; }
strong { color: #0F172A; }
.action { width: 100%; margin: 26px 0 28px; padding: 0; }
.button-cell { border-radius: 11px; }
.button-cell-primary, .button-cell-blue { background-color: {{ $c('sel-1') }}; }
.button-cell-success, .button-cell-green { background-color: #009766; }
.button-cell-error, .button-cell-red { background-color: #E0222C; }
.button { display: inline-block; padding: 15px 30px; border-radius: 11px; color: #FFFFFF; font-size: 18px; font-weight: 700; line-height: 24px; text-decoration: none; }
.subcopy { width: 100%; margin-top: 8px; }
.subcopy td { padding: 16px 18px; border: 1px solid {{ $c('accent-line') }}; border-radius: 11px; background-color: {{ $c('accent-bg') }}; }
.subcopy p { margin: 0; color: #475569; font-size: 16px; line-height: 25px; }
.break-all { word-break: break-all; }
.footer { padding: 24px 24px 0; text-align: center; }
.footer p { margin: 0 0 8px; color: #586579; font-size: 16px; line-height: 25px; text-align: center; }
.table table { width: 100%; margin: 24px 0; }
.table th { padding: 0 0 10px; border-bottom: 1px solid #DCE5F1; color: #0F172A; font-size: 16px; text-align: left; }
.table td { padding: 12px 0; color: #334155; font-size: 18px; line-height: 27px; }
.panel { margin: 22px 0; border-left: 4px solid {{ $c('sel-1') }}; }
.panel-content { padding: 16px 18px; background-color: {{ $c('accent-bg') }}; }
.panel-item p:last-of-type { margin-bottom: 0; }
