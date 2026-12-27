@props(['url'])
@php($logo = \App\Notify\MailLook::logo())
<tr>
<td class="brand">
<a href="{{ $url }}" class="brand-link">
@if ($logo)
<img src="{{ $logo['src'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ config('app.name') }}" class="brand-logo">
@else
<span class="brand-mark">&#10003;</span>
@endif
@if (! $logo || $logo['name'])
<span class="brand-name">{{ $slot }}</span>
@endif
</a>
</td>
</tr>
