@props(['ring' => true])

{{--
    The Cheedz mark: the shirt-on-a-hanger circle from the brand kit
    (public/logo.png, or the logo uploaded in Settings). It sits on a white
    disc so the blue ring still reads on the blue sidebar and on dark
    surfaces, and is contained rather than cropped so an uploaded logo of any
    shape shows whole. Size it from the call site, e.g. class="h-11 w-11".
    The inset comes from the image's own size, not padding: percentage padding
    is measured against the parent's width, so in a wide row it swallowed the
    whole mark.
--}}
<span {{ $attributes->class([
    'flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-white',
    'ring-1 ring-primary/20' => $ring,
]) }}>
    <img src="{{ $appBusinessLogo }}"
         alt="{{ $appBusinessName ?: config('app.name') }}"
         class="h-[88%] w-[88%] object-contain">
</span>
