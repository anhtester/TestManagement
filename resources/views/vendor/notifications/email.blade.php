@php
    // tiêu đề lớn của thư: câu thông báo, hoặc tiêu đề thư khi lời chào là "Xin chào …"
    $headline = ! empty($greeting) && str_ends_with((string) $subject, $greeting) ? $greeting : ($subject ?? config('app.name'));
@endphp
<x-mail::message>
<x-slot:hero>{{ $headline }}</x-slot:hero>
<x-slot:preheader>{{ $introLines[0] ?? '' }}</x-slot:preheader>
@if (empty($greeting))
**{{ __('Hello!') }}**
@elseif ($greeting !== $headline)
**{{ $greeting }}**
@endif

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="in_array($level, ['success', 'error'], true) ? $level : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-slot:subcopy>
{{ __(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    ['actionText' => $actionText]
) }} <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
@if (! empty($salutation))
<x-slot:note>{{ $salutation }}</x-slot:note>
@endif
</x-mail::message>
