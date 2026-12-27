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
.sky { padding: 24px 12px 0 !important; }
.ground { padding: 0 12px 32px !important; }
.card { width: 100% !important; }
.top { padding: 24px 20px 12px !important; }
.hero-title { font-size: 22px !important; line-height: 30px !important; }
.content-cell { padding: 0 20px 26px !important; }
.footer { padding: 20px 8px 0 !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>
@isset($preheader)
<div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">{{ $preheader }}</div>
@endisset
{{-- Hai hàng: nền xanh ôm phần đầu thẻ (logo, tiêu đề), nền sáng ôm phần còn lại. Không dùng ảnh nền để Outlook cũng hiện đúng;
     logo và tiêu đề chung một ô, chiều cao chẵn, để nền xanh không lọt qua khe thành vệt kẻ --}}
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="sky" align="center" bgcolor="{{ \App\Notify\MailLook::color('sel-1') }}">
<table class="card" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="top">
{!! $header ?? '' !!}
@isset($hero)
<h1 class="hero-title">{{ $hero }}</h1>
@endisset
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td class="ground" align="center">
<table class="card" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" bgcolor="#FFFFFF">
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
