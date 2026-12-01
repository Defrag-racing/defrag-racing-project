<x-mail::message>
# {{ __('Hi :name,', ['name' => $name]) }}

{{ __('An admin answered your report about the demo :demo.', ['demo' => $demo]) }}

**{{ __('Your report') }}**

{{ $reason }}

**{{ __('Answer') }}**

{!! nl2br(e($reply)) !!}

<x-mail::button :url="$url">
{{ __('My comps reports') }}
</x-mail::button>

defrag.racing
</x-mail::message>
