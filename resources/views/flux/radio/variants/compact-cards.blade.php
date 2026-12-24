@php
    $attributes = $attributes->class('min-h-10 min-w-0 items-center gap-2! px-3! py-2! wrap-anywhere [&_div]:min-w-0 [&_svg]:mt-0 [&>div:not([data-flux-radio-indicator])]:items-center [&>[data-flux-radio-indicator]]:mt-0 [&_[data-flux-heading]]:mb-0! [&_[data-flux-subheading]]:hidden');
@endphp

<flux:delegate-component :component="'radio.variants.cards'">{{ $slot }}</flux:delegate-component>
