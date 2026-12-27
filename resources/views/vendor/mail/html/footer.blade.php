<tr>
<td class="footer">
@if (trim($slot) !== '')
<p>{{ $slot }}</p>
@endif
<p>© {{ date('Y') }} {{ config('app.name') }}</p>
</td>
</tr>
