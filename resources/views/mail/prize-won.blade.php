<x-mail::message>
# {{ __('Congratulations, :name!', ['name' => $name]) }}

{{ __('You won :amount in :source.', ['amount' => $amount, 'source' => $source]) }}
@if ($map)

{{ __('Map: :map', ['map' => $map]) }}
@endif

{{ __('Tell us how you want to receive it: a bank transfer, Revolut, crypto or a Steam wallet top-up. You can also give the prize back to the community.') }}

<x-mail::button :url="$url">
{{ __('Choose how to get your prize') }}
</x-mail::button>

{{ __('This link is only for you. Do not share it.') }}

{{ __('If the button does not work, open this address:') }}
{{ $url }}

defrag.racing
</x-mail::message>
