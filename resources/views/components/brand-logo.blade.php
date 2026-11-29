@props(['markClass' => 'h-20 w-20'])

{{--
    The stacked Cheedz logo (mark, name and "Wash • Dry • Fold") for login
    screens and the landing hero. The tagline is set in HTML beside it, not
    in the artwork, so it can change without new art. When the owner has
    uploaded their own logo in Settings, that is shown instead, as the round
    mark, since the stacked artwork would contradict it.
--}}
@if($appSettings?->business_logo)
    <x-brand-mark :class="$markClass" />
@else
    <img src="{{ asset('brand/logo-stacked.png') }}" width="640" height="538"
         alt="{{ $appBusinessName ?: config('app.name') }}: Wash, Dry, Fold."
         {{ $attributes->class(['object-contain']) }}>
@endif
