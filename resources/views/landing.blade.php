@extends('layouts.public')

@section('page_title', $appOnlineBooking ? 'Pickup & delivery in Kabankalan City' : 'Laundry shop in Kabankalan City')

@php
    $businessName = $appBusinessName ?: config('app.name');
    $contactNumber = $settings?->contact_number;

    // The price list never uses centavos, so "₱30" rather than "₱30.00".
    $peso = fn ($amount) => '₱'.number_format((float) $amount, fmod((float) $amount, 1) ? 2 : 0);
@endphp

@section('content')

{{-- ══════════════════════════════ HERO ══════════════════════════════ --}}
{{-- The promise and Wash / Dry / Fold on the left, the Cheedz logo and
     tagline on the right, over the brand's bubbles-and-waves artwork.
     `isolate` keeps the -z-10 art inside this section instead of falling
     behind the site's fixed backdrop. --}}
<section class="relative isolate overflow-hidden bg-[#E6F6FF]">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10" style="--bubble-x: 0; --bubble-y: 0;">
        <img src="{{ asset('brand/cheedz-background.svg') }}" alt="" width="1600" height="900"
             class="h-full w-full object-cover object-bottom">
        {{-- Keeps the copy crisp where the art's bubbles sit behind it. Kept to
             the sky above the waves, which would turn grey under a white wash. --}}
        <div class="absolute inset-x-0 top-0 h-[62%] bg-gradient-to-r from-[#F5FBFF]/85 via-[#F5FBFF]/40 to-transparent"></div>
        <span class="laundry-bubble left-[6%] top-[18%] h-6 w-6 [--delay:-1s]"></span>
        <span class="laundry-bubble left-[44%] top-[10%] h-4 w-4 [--delay:-3s]"></span>
        <span class="laundry-bubble right-[8%] top-[58%] h-8 w-8 [--delay:-5s]"></span>
        <span class="laundry-bubble left-[38%] bottom-[30%] hidden h-5 w-5 [--delay:-2s] sm:block"></span>
    </div>

    <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 pt-10 pb-28 sm:gap-14 sm:px-6 sm:pt-14 sm:pb-36 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16 lg:px-8 lg:pt-16 lg:pb-44">
        <div>
            @if($appOnlineBooking)
            <span class="inline-flex items-center gap-2 rounded-full border border-primary/25 bg-white/70 px-3.5 py-1.5 text-[11px] font-semibold tracking-[0.16em] text-primary uppercase">
                <span class="relative flex h-1.5 w-1.5">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-60"></span>
                    <span class="relative inline-flex h-1.5 w-1.5 rounded-full bg-primary"></span>
                </span>
                Pickup &amp; delivery available
            </span>
            @endif

            <h1 class="mt-5 font-display text-[2.35rem] leading-[1.08] font-extrabold tracking-tight text-[#073C68] sm:mt-6 sm:text-6xl lg:text-[4rem]">
                Fresh, Clean,<br>
                and <span class="bg-gradient-to-r from-[#0875B8] to-[#16A9E4] bg-clip-text text-transparent">Ready for You!</span>
            </h1>

            <p class="mt-4 max-w-lg text-[15px] leading-relaxed text-[#3F5670] sm:mt-6 sm:text-[17px]">
                @if($appOnlineBooking)
                    Fast, affordable and hassle-free laundry services. Book a pickup in about a minute: we collect at
                    your door, wash, dry and fold, and bring everything back fresh and on time.
                @else
                    Fast, affordable and hassle-free laundry services. We wash, dry and fold, so everything is fresh
                    and ready for you on time.
                @endif
            </p>

            {{-- Wash / Dry / Fold, as on the brand board. --}}
            <ul class="mt-6 flex gap-2.5 sm:mt-8 sm:gap-3">
                @foreach ([['laundry', 'Wash'], ['wind', 'Dry'], ['layers', 'Fold']] as [$icon, $label])
                    <li class="flex w-20 flex-col items-center gap-1.5 rounded-2xl border border-white bg-white/85 px-2 py-3 text-center shadow-[0_12px_28px_-18px_rgba(7,60,104,0.55)] sm:w-24 sm:py-3.5">
                        <span data-lucide="{{ $icon }}" class="h-6 w-6 text-primary sm:h-7 sm:w-7"></span>
                        <span class="text-xs font-semibold text-[#073C68] sm:text-sm">{{ $label }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="mt-7 flex flex-col gap-3 sm:mt-9 sm:flex-row sm:items-center">
                @if($appOnlineBooking)
                <a href="#book"
                   class="group inline-flex h-13 items-center justify-center gap-2.5 rounded-full bg-[#073C68] px-7 text-[15px] font-semibold text-white shadow-xl shadow-[#073C68]/25 transition hover:bg-primary hover:shadow-2xl hover:shadow-primary/30">
                    <span data-lucide="truck" class="h-4.5 w-4.5"></span>
                    Schedule a Laundry
                    <span data-lucide="arrow-right" class="h-4 w-4 transition-transform group-hover:translate-x-0.5"></span>
                </a>
                @elseif($contactNumber)
                <a href="tel:{{ preg_replace('/\s+/', '', $contactNumber) }}"
                   class="inline-flex h-13 items-center justify-center gap-2.5 rounded-full bg-[#073C68] px-7 text-[15px] font-semibold text-white shadow-xl shadow-[#073C68]/25 transition hover:bg-primary hover:shadow-2xl hover:shadow-primary/30">
                    <span data-lucide="phone" class="h-4.5 w-4.5"></span>
                    Call {{ $contactNumber }}
                </a>
                @endif
                <a href="#track"
                   class="inline-flex h-13 items-center justify-center gap-2.5 rounded-full border border-primary/25 bg-white/80 px-6 text-[15px] font-semibold text-[#073C68] transition hover:border-primary/50 hover:bg-white">
                    <span data-lucide="search" class="h-4 w-4"></span>
                    Track my order
                </a>
            </div>

            @if($openRequests->isNotEmpty())
                <a href="{{ route('customer.bookings.index') }}"
                   class="mt-5 inline-flex items-center gap-2 rounded-full border border-primary/20 bg-white/80 px-4 py-2 text-xs font-bold text-[#073C68]">
                    <span data-lucide="calendar" class="h-4 w-4 text-primary"></span>
                    {{ $openRequests->count() }} upcoming {{ Str::plural('pickup', $openRequests->count()) }} &middot; View
                </a>
            @endif

            @php
                // The SMS promise only appears when SMS is actually enabled.
                $heroStats = [['24h', 'Standard turnaround']];

                // Pickup and delivery is not advertised while online booking is off.
                if ($appOnlineBooking) {
                    $heroStats[] = $settings?->free_delivery_minimum_kilos
                        ? [rtrim(rtrim(number_format((float) $settings->free_delivery_minimum_kilos, 2), '0'), '.').' kg+', 'Free pickup & delivery']
                        : ['Doorstep', 'Pickup & delivery'];
                }

                if ($settings?->sms_enabled) {
                    $heroStats[] = ['SMS', 'Updates at every step'];
                }

                // No branch count here: with one shop, "1 Branch near you"
                // reads as a chain that is not there. The row sizes itself to
                // however many stats remain, so two do not leave a gap.
                // Written out in full because Tailwind only builds classes it
                // can read in the source.
                $heroStatColumns = count($heroStats) >= 3 ? 'grid-cols-3' : 'grid-cols-2';
            @endphp
            <dl class="mt-9 grid max-w-lg {{ $heroStatColumns }} gap-4 border-t border-primary/15 pt-6 sm:mt-12 sm:gap-6 sm:pt-8">
                @foreach ($heroStats as [$value, $label])
                    <div>
                        <dt class="font-display text-xl font-extrabold text-primary sm:text-2xl">{{ $value }}</dt>
                        <dd class="mt-1 text-[12px] leading-snug text-[#3F5670] sm:text-[13px]">{{ $label }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        {{-- Hero visual: the Cheedz logo with the tagline ribbon under it.
             Hidden on a phone, where the header already carries the mark and
             the headline and buttons should own the first screen. --}}
        <div class="relative mx-auto hidden w-full max-w-lg sm:block">
            <div class="relative mx-auto aspect-square w-full">
                <div class="absolute inset-[4%] rounded-full bg-white/75 shadow-2xl shadow-primary/20 ring-1 ring-white"></div>
                <div class="absolute inset-0 flex flex-col items-center justify-center gap-5 px-[12%] pt-[4%]">
                    <x-brand-logo mark-class="h-[58%] w-[58%] shadow-lg shadow-primary/10" fetchpriority="high"
                                  class="h-auto w-full drop-shadow-[0_18px_30px_rgba(7,60,104,0.18)]" />
                    <p class="-skew-x-6 rounded-md bg-gradient-to-r from-[#073C68] via-[#0875B8] to-[#16A9E4] px-6 py-2 font-display text-base font-bold whitespace-nowrap text-white italic shadow-lg shadow-primary/25 lg:text-lg">
                        <span class="inline-block skew-x-6">{{ $appTagline }}</span>
                    </p>
                </div>
            </div>

            {{-- Floating proof cards, over the logo's corners. --}}
            <div>
                <div class="absolute -top-2 -left-4 rounded-2xl border border-white bg-white/95 px-4 py-3 shadow-xl shadow-primary/10 backdrop-blur">
                    <div class="flex items-center gap-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#16A9E4]/15 text-[#0E8BC6]">
                            <span data-lucide="sparkles" class="h-4.5 w-4.5"></span>
                        </span>
                        <div>
                            <p class="text-[13px] font-semibold text-[#073C68]">Gentle on fabric</p>
                            <p class="text-[11px] text-[#5B7088]">Skin-safe detergents</p>
                        </div>
                    </div>
                </div>

                <div class="absolute -right-2 -bottom-8 rounded-2xl border border-white bg-white/95 px-4 py-3 shadow-xl shadow-primary/10 backdrop-blur">
                    <div class="flex items-center gap-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary/12 text-primary">
                            <span data-lucide="packageCheck" class="h-4.5 w-4.5"></span>
                        </span>
                        <div>
                            <p class="text-[13px] font-semibold text-[#073C68]">Folded, not crumpled</p>
                            <p class="text-[11px] text-[#5B7088]">Sorted per household</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ══════════════════════════════ SERVICES ══════════════════════════════ --}}
<section id="services" class="scroll-mt-20 px-4 pt-16 sm:pt-20 lg:scroll-mt-24 lg:pt-28">
    <div class="mx-auto max-w-6xl">
        <div class="text-center md:text-left">
            <p class="text-xs font-bold tracking-[0.3em] text-cc-brown uppercase">What We Do</p>
            <h2 class="cc-title mt-2">Wash &bull; Dry &bull; Fold &bull; Repeat</h2>
            <p class="cc-subtitle mt-1">
                Simple laundry care designed around your schedule.
                {{ $appOnlineBooking ? 'Choose your service, book a pickup, and let us take care of the rest.' : 'Choose your service and let us take care of the rest.' }}
            </p>
        </div>

        <div class="mt-6 grid gap-8 md:grid-cols-[0.95fr_1.05fr] md:items-start lg:gap-12">
            {{-- The brand illustration, with the promise in a navy panel. --}}
            <div class="relative mx-auto w-full max-w-md md:sticky md:top-24 md:mx-0 md:max-w-none">
                <div class="overflow-hidden rounded-[1.75rem] bg-[#073C68] shadow-[0_30px_60px_-36px_rgba(7,60,104,0.6)] ring-1 ring-cc-line">
                    <img src="{{ asset('brand/cheedz-laundry-scene.svg') }}" width="800" height="560" loading="lazy" decoding="async"
                         alt="Two washers mid-cycle, a stack of freshly folded towels and a clean shirt on a hanger"
                         class="block w-full">
                    <div class="flex items-center gap-4 bg-gradient-to-r from-[#073C68] to-[#07538B] p-5 text-white sm:p-6">
                        <x-brand-mark :ring="false" class="h-12 w-12 shadow-lg sm:h-14 sm:w-14" />
                        <div class="min-w-0">
                            <p class="font-display text-xl font-extrabold tracking-tight sm:text-2xl">Wash &bull; Dry &bull; Fold</p>
                            <p class="mt-0.5 text-sm text-[#B8E9FA]">Fresh, clean and ready to wear.</p>
                        </div>
                    </div>
                    <p class="bg-gradient-to-r from-[#0875B8] to-[#16A9E4] px-5 py-2.5 text-center font-display text-sm font-bold text-white italic sm:text-base">
                        {{ $appTagline }}
                    </p>
                </div>
            </div>

            <div>
        {{-- Pinned services and bundles, so every price here is the live one. --}}
        @if($offerings->isEmpty())
            <div class="cc-card px-6 py-12 text-center">
                <span class="cc-icon-tile mx-auto h-14 w-14"><span data-lucide="tag" class="h-6 w-6"></span></span>
                <p class="mt-5 font-bold text-cc-deep">Our service list is being updated</p>
                <p class="cc-subtitle mx-auto mt-1.5 max-w-sm">{{ $appOnlineBooking ? 'Please call the branch to book in the meantime. Online booking will be back shortly.' : 'Please call the branch for our services and prices.' }}</p>
            </div>
        @else
            {{-- Two columns of cards on every screen, like the POS tiles, so a
                 phone shows the whole price list in half the scrolling. --}}
            <div class="grid grid-cols-2 gap-2.5 sm:gap-3 lg:gap-4">
                @foreach ($offerings as $offering)
                    {{-- Block form on purpose: the one-line form, in a file that
                         also uses the block form, makes Blade swallow everything
                         up to the next closing tag. --}}
                    @php $unit = $offering['unit_short'] ?: null; @endphp
                    <{{ $appOnlineBooking ? 'a' : 'div' }} @if($appOnlineBooking) href="#book" @click="$dispatch('preselect-offering', '{{ $offering['key'] }}')" @endif
                       class="cc-card group relative flex min-w-0 flex-col items-start gap-2 p-3 sm:gap-2.5 sm:p-4 lg:gap-3 lg:p-5 {{ $appOnlineBooking ? 'transition hover:-translate-y-0.5 hover:border-cc-tan' : '' }}">
                        <span class="cc-icon-tile h-10 w-10 rounded-xl sm:h-12 sm:w-12 lg:h-14 lg:w-14 lg:rounded-2xl">
                            <span data-lucide="{{ $offering['icon'] }}" class="h-5 w-5 sm:h-6 sm:w-6 lg:h-7 lg:w-7"></span>
                        </span>
                        @if($appOnlineBooking)
                        {{-- Tapping adds it to the booking, POS style. --}}
                        <span class="absolute top-3 right-3 flex h-8 w-8 items-center justify-center rounded-full bg-cc-brown text-white shadow-sm transition group-hover:scale-105 sm:top-4 sm:right-4 lg:top-5 lg:right-5 lg:h-9 lg:w-9" aria-hidden="true">
                            <span data-lucide="plus" class="h-4 w-4"></span>
                        </span>
                        @endif
                        <span class="block w-full min-w-0">
                            <span class="block text-[13px] leading-snug font-bold break-words text-cc-deep sm:text-[15px] lg:text-base">
                                {{ $offering['name'] }}
                                @if($offering['type'] === 'preset')
                                    <span class="ml-0.5 inline-block rounded-full bg-cc-soft px-1.5 py-0.5 align-middle text-[9px] font-bold tracking-wide text-cc-brown uppercase">Bundle</span>
                                @endif
                            </span>
                            <span class="mt-1 block font-display text-base leading-tight font-bold text-cc-brown sm:text-lg lg:text-xl">
                                {{ $peso($offering['price']) }}@if($unit)<span class="text-xs sm:text-sm lg:text-base"> / {{ $unit }}</span>@endif
                            </span>
                            @if($offering['includes'])
                                <span class="mt-1 line-clamp-3 block text-[11px] leading-snug text-cc-muted sm:text-xs sm:leading-relaxed">{{ implode(' + ', $offering['includes']) }}</span>
                            @elseif($offering['blurb'])
                                <span class="mt-1 line-clamp-3 block text-[11px] leading-snug text-cc-muted sm:text-xs sm:leading-relaxed">{{ $offering['blurb'] }}</span>
                            @endif
                        </span>
                    </{{ $appOnlineBooking ? 'a' : 'div' }}>
                @endforeach
            </div>

            @php
                // Full Service is not its own product: any Regular service plus
                // a detergent and a fabric conditioner. Built from the live
                // prices so the "from" figure is always right.
                $regulars = $offerings->filter(fn ($offering) => $offering['type'] === 'service' && \App\Support\FullService::isRegular($offering['name']));
                $detergents = $addons->where('report_category', \App\Support\FullService::DETERGENT)->values();
                $fabcons = $addons->where('report_category', \App\Support\FullService::FABCON)->values();
                $fullServiceFrom = $regulars->isNotEmpty() && $detergents->isNotEmpty() && $fabcons->isNotEmpty()
                    ? $regulars->min('price') + $detergents->min('price') + $fabcons->min('price')
                    : null;
            @endphp
            @if($fullServiceFrom !== null)
                <div class="cc-card mt-3 overflow-hidden sm:mt-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 bg-gradient-to-r from-[#073C68] to-[#0875B8] px-4 py-3.5 text-white sm:px-5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15"><span data-lucide="sparkles" class="h-5 w-5"></span></span>
                            <div class="min-w-0">
                                <p class="font-display text-base font-bold sm:text-lg">Full Service</p>
                                <p class="text-xs text-[#B8E9FA] sm:text-sm">Regular + Detergent + Fabcon</p>
                            </div>
                        </div>
                        <p class="font-display text-lg leading-none font-bold sm:text-xl">from {{ $peso($fullServiceFrom) }}<span class="text-xs font-semibold text-[#B8E9FA] sm:text-sm"> / load</span></p>
                    </div>
                    <div class="grid gap-3 p-4 text-sm sm:grid-cols-2 sm:p-5">
                        @foreach ([['Detergent', 'droplets', $detergents], ['Fabric conditioner', 'sparkles', $fabcons]] as [$groupLabel, $groupIcon, $groupItems])
                            <div>
                                <p class="flex items-center gap-1.5 text-[11px] font-bold tracking-[0.18em] text-cc-muted uppercase">
                                    <span data-lucide="{{ $groupIcon }}" class="h-3.5 w-3.5"></span>{{ $groupLabel }} <span class="tracking-normal normal-case">(pick one)</span>
                                </p>
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($groupItems as $item)
                                        <li class="rounded-full bg-cc-soft px-2.5 py-1 text-xs font-semibold text-cc-deep">{{ $item['name'] }} <span class="text-cc-brown">+{{ $peso($item['price']) }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                        <p class="text-xs leading-relaxed text-cc-muted sm:col-span-2">
                            Choose any Regular service and add one detergent and one fabric conditioner: it automatically becomes Full Service. With only one of the two, it stays Regular.
                        </p>
                    </div>
                </div>
            @endif

        @endif
            </div>
        </div>
    </div>
</section>

{{-- Booking and its three steps: hidden when online booking is off (Settings > Global). --}}
@if($appOnlineBooking)
{{-- ══════════════════════════════ HOW IT WORKS ══════════════════════════════ --}}
<section id="how" class="scroll-mt-20 px-4 pt-16 sm:pt-20 lg:scroll-mt-24 lg:pt-28">
    <div class="mx-auto max-w-6xl">
        <div class="text-center md:text-left">
            <p class="text-xs font-bold tracking-[0.3em] text-cc-brown uppercase">Easy as 1-2-3</p>
            <h2 class="cc-title mt-2">We make laundry easier for you.</h2>
        </div>

        <ol class="mt-6 grid gap-3 sm:grid-cols-3 lg:gap-4">
            @foreach ([
                ['calendar', 'Book', 'Tell us what you need, your pickup address, and your preferred date and time.'],
                ['truck', 'We Pick Up', 'Have your laundry ready. Our team will pick it up and bring it to '.$businessName.'.'],
                ['packageCheck', 'Fresh & Ready', 'We wash, dry, fold and care for your laundry, then arrange delivery back to you.'],
            ] as $index => [$icon, $title, $body])
                <li class="cc-card relative p-4 sm:p-5">
                    <span class="absolute top-3 right-3 flex h-6 w-6 items-center justify-center rounded-full bg-cc-brown text-[11px] font-bold text-white">{{ $index + 1 }}</span>
                    <span class="cc-icon-tile h-11 w-11"><span data-lucide="{{ $icon }}" class="h-5 w-5"></span></span>
                    <h3 class="mt-3 font-display text-lg leading-tight font-bold text-cc-deep">{{ $title }}</h3>
                    <p class="mt-1 text-xs leading-relaxed text-cc-muted sm:text-sm">{{ $body }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- ══════════════════════════════ BOOKING FORM ══════════════════════════════ --}}
@include('partials.booking-form')
@endif

{{-- ══════════════════════════════ TRACK ══════════════════════════════ --}}
<section id="track" class="scroll-mt-20 px-4 pt-16 sm:pt-20 lg:scroll-mt-24 lg:pt-28">
    {{-- Desktop: the explanation and help on the left, the form on the right. --}}
    <div class="cc-card mx-auto max-w-xl p-5 sm:p-8 lg:grid lg:max-w-6xl lg:grid-cols-2 lg:gap-x-14 lg:p-12">
        <div>
            <span class="cc-icon-tile mb-5 hidden h-14 w-14 lg:flex"><span data-lucide="search" class="h-6 w-6"></span></span>
            <h2 class="cc-title">Track My Laundry</h2>
            <p class="cc-subtitle mt-1.5 lg:max-w-md">Enter your booking number and the mobile number you booked with to check the status of your laundry.</p>
        </div>

        <form method="POST" action="{{ route('track') }}" class="mt-6 space-y-3 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0 lg:self-center">
            @csrf
            <div>
                <label for="track_reference" class="sr-only">Booking number</label>
                <div class="relative">
                    <span data-lucide="search" class="pointer-events-none absolute top-1/2 left-4 h-4.5 w-4.5 -translate-y-1/2 text-cc-muted"></span>
                    <input id="track_reference" type="text" name="reference_no" value="{{ old('reference_no') }}" required
                           autocapitalize="characters" autocomplete="off" placeholder="Booking number (e.g. PU-260908-0001)"
                           class="cc-input pl-11">
                </div>
                @error('reference_no') <p class="cc-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="track_phone" class="sr-only">Mobile number</label>
                <div class="relative">
                    <span data-lucide="smartphone" class="pointer-events-none absolute top-1/2 left-4 h-4.5 w-4.5 -translate-y-1/2 text-cc-muted"></span>
                    <input id="track_phone" type="tel" name="phone" value="{{ old('phone') }}" required
                           inputmode="tel" autocomplete="tel" placeholder="Mobile number (09XX XXX XXXX)"
                           class="cc-input pl-11">
                </div>
                @error('phone') <p class="cc-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="cc-btn w-full">Track</button>
        </form>

        @if($contactNumber || $settings?->business_email)
            <div class="mt-6 border-t border-cc-line pt-5 text-center text-sm lg:self-end lg:text-left">
                <p class="text-cc-muted">Need help? Contact us at</p>
                <div class="mt-2 flex flex-col items-center gap-1.5 font-semibold text-cc-deep lg:items-start">
                    @if($contactNumber)
                        <a href="tel:{{ preg_replace('/\s+/', '', $contactNumber) }}" class="inline-flex items-center gap-2 hover:text-cc-brown">
                            <span data-lucide="phone" class="h-4 w-4 text-cc-brown"></span>{{ $contactNumber }}
                        </a>
                    @endif
                    @if($settings?->business_email)
                        <a href="mailto:{{ $settings->business_email }}" class="inline-flex items-center gap-2 break-all hover:text-cc-brown">
                            <span data-lucide="mail" class="h-4 w-4 text-cc-brown"></span>{{ $settings->business_email }}
                        </a>
                    @endif
                </div>
            </div>
        @endif
    </div>
</section>

{{-- ══════════════════════════════ ABOUT & CONTACT ══════════════════════════════ --}}
<section id="about" class="scroll-mt-20 px-4 pt-16 sm:pt-20 lg:scroll-mt-24 lg:pt-28">
    {{-- Side by side from lg: at tablet width the half-card squeezed the four
         feature tiles into columns a few words wide. --}}
    <div class="cc-card mx-auto max-w-6xl overflow-hidden lg:grid lg:grid-cols-2">
        {{-- The brand mark floating over the bubbles-and-waves artwork. --}}
        <div class="relative min-h-52 overflow-hidden bg-[#E6F6FF] md:min-h-72 lg:min-h-full">
            <img src="{{ asset('brand/cheedz-background.svg') }}" width="1600" height="900" loading="lazy" decoding="async"
                 alt="" class="absolute inset-0 h-full w-full object-cover object-bottom">
            <div class="absolute inset-x-0 top-[14%] flex flex-col items-center gap-3 lg:top-[24%]">
                <x-brand-mark class="h-24 w-24 shadow-2xl shadow-primary/25 sm:h-28 sm:w-28 lg:h-36 lg:w-36" />
                <p class="rounded-full bg-white/85 px-4 py-1.5 font-display text-sm font-bold text-[#073C68] italic shadow-sm">{{ $appTagline }}</p>
            </div>
        </div>

        <div class="p-5 sm:p-8">
            <p class="text-xs font-bold tracking-[0.3em] text-cc-brown uppercase">About {{ $businessName }}</p>
            <h2 class="cc-title mt-2 text-[1.75rem] sm:text-3xl">Thoughtful laundry care, made local.</h2>
            <p class="mt-3 text-sm leading-relaxed text-cc-muted">
                {{ $businessName }} was created to make everyday laundry feel a little lighter. From the wash to the
                fold, we believe your clothes deserve careful handling and your time deserves to be spent on what matters.
            </p>
            <p class="mt-2.5 text-sm leading-relaxed text-cc-muted">
                Rooted in {{ $settings?->business_address ?: 'Kabankalan City' }}, we&rsquo;re here to offer dependable
                {{ $appOnlineBooking ? 'laundry care with the convenience of pickup and delivery.' : 'laundry care.' }}
            </p>

            {{-- The brand's motto and its three-step promise. --}}
            <div class="cc-soft mt-5 px-4 py-4">
                <p class="font-display text-lg leading-tight font-bold text-cc-deep italic">&ldquo;{{ $appTagline }}&rdquo;</p>
                <p class="mt-2 text-sm leading-relaxed text-cc-muted">
                    That is the whole deal. Hand us the pile, take the afternoon back, and get it home fresh and folded.
                </p>
                <ul class="mt-3 grid grid-cols-3 gap-2 text-center">
                    @foreach ([['laundry', 'Wash', 'Sorted by colour and fabric'], ['wind', 'Dry', 'The right heat for each load'], ['layers', 'Fold', 'Neatly packed per household']] as [$icon, $label, $line])
                        <li class="rounded-xl bg-white/80 px-2 py-2.5">
                            <span data-lucide="{{ $icon }}" class="mx-auto h-5 w-5 text-cc-brown"></span>
                            <span class="mt-1 block text-xs font-bold text-cc-deep">{{ $label }}</span>
                            <span class="mt-0.5 block text-[10px] leading-snug text-cc-muted">{{ $line }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <ul class="mt-5 space-y-3 text-sm text-cc-ink">
                @if($settings?->business_address)
                    <li class="flex items-start gap-3">
                        <span data-lucide="map-pin" class="mt-0.5 h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        {{ $settings->business_address }}
                    </li>
                @endif
                @if($contactNumber)
                    <li class="flex items-center gap-3">
                        <span data-lucide="phone" class="h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        <a href="tel:{{ preg_replace('/\s+/', '', $contactNumber) }}" class="font-semibold hover:text-cc-brown">{{ $contactNumber }}</a>
                    </li>
                @endif
                @if($settings?->business_email)
                    <li class="flex items-center gap-3">
                        <span data-lucide="mail" class="h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        <a href="mailto:{{ $settings->business_email }}" class="font-semibold break-all hover:text-cc-brown">{{ $settings->business_email }}</a>
                    </li>
                @endif
                @if($appOnlineBooking && $pickupHours)
                    <li class="flex items-center gap-3">
                        <span data-lucide="time" class="h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        {{-- The span the pickup windows cover, from Settings. --}}
                        Pickups daily, {{ $pickupHours }}
                    </li>
                @endif
                {{-- Opening hours: desktop only, so the phone layout is unchanged. --}}
                @foreach($branchHours as $hours)
                    <li class="hidden items-start gap-3 lg:flex">
                        <span data-lucide="store" class="mt-0.5 h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        <span>
                            <span class="block font-semibold">{{ $branchHours->count() > 1 ? $hours['branch'].' hours' : 'Store hours' }}</span>
                            @foreach($hours['lines'] as $line)
                                <span class="block text-cc-muted">{{ $line }}</span>
                            @endforeach
                        </span>
                    </li>
                @endforeach
                @if($settings?->facebook_url)
                    <li class="flex items-center gap-3">
                        <span data-lucide="message-circle" class="h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        {{-- Read off the saved URL: the handle was hard-coded here,
                             so changing the page in settings left the old one showing. --}}
                        <a href="{{ $settings->facebook_url }}" target="_blank" rel="noopener" class="font-semibold hover:text-cc-brown">
                            {{ rtrim(preg_replace('#^https?://(www\.)?#i', '', $settings->facebook_url), '/') }}
                        </a>
                    </li>
                @endif
            </ul>

            <div class="mt-6 grid gap-2.5 sm:grid-cols-2">
                @foreach ([
                    ['shieldCheck', 'Nothing gets mixed up', 'Every booking is bagged, tagged and washed on its own.'],
                    ['scale', 'Weighed in front of you', 'Weight and total confirmed before a machine starts.'],
                    $settings?->sms_enabled
                        ? ['sms', 'Never left guessing', $appOnlineBooking ? 'An SMS when we collect, when it is ready and on the way.' : 'An SMS when we receive your laundry and when it is ready.']
                        : ['phone', 'Never left guessing', 'We call ahead at every step that matters.'],
                    ['heart', 'Fabric-first care', 'Colour sorting, the right temperatures, hand-finished folds.'],
                ] as [$icon, $title, $body])
                    <div class="cc-soft flex items-start gap-3 px-3.5 py-3">
                        <span data-lucide="{{ $icon }}" class="mt-0.5 h-4.5 w-4.5 shrink-0 text-cc-brown"></span>
                        <div>
                            <p class="text-sm font-bold text-cc-deep">{{ $title }}</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-cc-muted">{{ $body }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>

@endsection
