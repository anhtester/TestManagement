<x-mail::layout>
@isset($hero)
<x-slot:hero>{{ $hero }}</x-slot:hero>
@endisset
@isset($preheader)
<x-slot:preheader>{{ $preheader }}</x-slot:preheader>
@endisset
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>
{!! $slot !!}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset
<x-slot:footer>
<x-mail::footer>
{{ $note ?? '' }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
