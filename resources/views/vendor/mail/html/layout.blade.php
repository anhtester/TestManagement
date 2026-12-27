<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 640px) {
.wrapper-cell { padding: 20px 10px !important; }
.card { width: 100% !important; }
.hero { padding: 26px 22px !important; }
.hero-title { font-size: 24px !important; line-height: 32px !important; }
.content-cell { padding: 26px 22px !important; }
.brand { padding: 0 12px 18px !important; }
.footer { padding: 20px 12px 0 !important; }
.button { display: block !important; text-align: center !important; }
.button-table { width: 100% !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>
@isset($preheader)
<div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">{{ $preheader }}</div>
@endisset
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="wrapper-cell" align="center">
<table class="card" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}
@isset($hero)
<tr>
<td class="hero" bgcolor="{{ \App\Notify\MailLook::color('sel-1') }}">
<h1 class="hero-title">{{ $hero }}</h1>
</td>
</tr>
@endisset
<tr>
<td class="content-cell {{ isset($hero) ? '' : 'content-cell--top' }}">
{!! Illuminate\Mail\Markdown::parse($slot) !!}
{!! $subcopy ?? '' !!}
</td>
</tr>
{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
