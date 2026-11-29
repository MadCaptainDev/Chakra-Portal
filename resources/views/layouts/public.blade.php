@php
    /*
    | Chrome for the public site -- the landing page and the portfolio screen.
    | Both used to be standalone documents; the header and footer live here so
    | there is one of each.
    |
    | Section links are anchors on the landing page and absolute links to it
    | from anywhere else, so the same nav works on every public screen.
    */
    $onHome = request()->routeIs('home');

    // Links back to the landing page carry the page the visitor was reading, so
    // the enquiry form can record what actually persuaded them. On the landing
    // page itself these stay plain anchors -- no reload, and nothing to record.
    $source = $enquirySource ?? 'landing';
    $anchor = fn (string $hash) => $onHome
        ? $hash
        : route('home', $hash === '#contact' ? ['from' => $source] : []).$hash;

    // Work only appears once there is work to show -- see PublicLayout.
    $navLinks = array_filter([
        'Services' => $anchor('#services'),
        'Work' => ($hasPortfolio ?? false) ? route('portfolio') : null,
        // Its own page once people are switched on in Website → Team page.
        'Team' => \App\Models\TeamMember::visible()->exists() ? route('team') : $anchor('#team'),
        'Contact' => $anchor('#contact'),
        'Free audit' => route('audit.create'),
    ]);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Chakra Productions — Video content studio' }}</title>
    <meta name="description" content="{{ $description ?? 'Chakra Productions is a video content studio: short-form, YouTube long-form, scripting, editing and publishing, taken from idea to posted.' }}">

    {{-- The share card. og:image points at a purpose-built 1200x630 image, not
         the header logo: WhatsApp, Facebook and LinkedIn all drop an image
         under roughly 200px a side, and they composite transparent PNGs onto
         black, so the small transparent logo showed as no preview at all. The
         explicit width/height let a scraper lay the card out before it has
         finished fetching the file. A page with a picture of its own -- a case
         study's cover -- shares that instead. --}}
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    <meta property="og:locale" content="en_IN">
    <meta property="og:title" content="{{ $title ?? 'Chakra Productions' }}">
    <meta property="og:description" content="{{ $description ?? 'A video content studio. Idea to posted.' }}">
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    <meta property="og:url" content="{{ $canonical ?? url()->current() }}">
    <meta property="og:site_name" content="Chakra Productions">
    @if ($image ?? null)
        <meta property="og:image" content="{{ $image }}">
    @else
        <meta property="og:image" content="{{ asset('images/og-image.png') }}">
        <meta property="og:image:type" content="image/png">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="Chakra Productions — a video content studio.">
    @endif

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title ?? 'Chakra Productions' }}">
    <meta name="twitter:description" content="{{ $description ?? 'A video content studio. Idea to posted.' }}">
    <meta name="twitter:image" content="{{ ($image ?? null) ?: asset('images/og-image.png') }}">

    {{-- schema.org structured data (App\Support\Seo), one object a script. --}}
    @foreach ($schema ?? [] as $object)
        <script type="application/ld+json">{!! json_encode($object, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endforeach

    @include('partials.favicon')

    @php
        // The marketing pages count their visitors and offer WhatsApp. Client
        // links on this same layout (proposals, reports, approvals) do neither.
        $marketing = in_array(request()->route()?->getName(), ['home', 'portfolio', 'portfolio.detail', 'team', 'privacy', 'terms', 'audit.create', 'audit.show'], true);
    @endphp
    @if ($marketing)
        <meta name="site-track" content="{{ url('/') }}" @auth data-staff="1" @endauth>
    @endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="antialiased bg-brand-900 text-white" x-data="{ menuOpen: false }">

    {{-- Over the homepage's full-screen film the header floats, transparent,
         and turns solid once the film is scrolled past (data-film-end marks
         where it ends) or the menu opens. Everywhere else it is the usual
         sticky bar. --}}
    @if (request()->routeIs('home', 'showreel'))
        <header x-data="{
                    solid: false,
                    watch() {
                        const end = document.querySelector('[data-film-end]');
                        const check = () => { this.solid = end ? end.getBoundingClientRect().top <= 80 : window.scrollY > 10; };
                        check();
                        window.addEventListener('scroll', check, { passive: true });
                        window.addEventListener('resize', check);
                    },
                }"
                x-init="watch()"
                :class="solid || menuOpen ? 'bg-brand-900/90 backdrop-blur border-white/10' : 'bg-gradient-to-b from-brand-900/80 to-transparent border-transparent'"
                class="fixed inset-x-0 top-0 z-40 border-b border-transparent transition-colors duration-300">
    @else
        <header class="sticky top-0 z-40 bg-brand-900/90 backdrop-blur border-b border-white/10">
    @endif
        <div class="max-w-7xl mx-auto px-5 sm:px-8">
            <div class="flex items-center justify-between h-16 sm:h-20">
                <a href="{{ $onHome ? '#top' : route('home') }}" class="flex items-center shrink-0">
                    <x-application-logo class="h-8 sm:h-10 w-auto" />
                    <span class="sr-only">Chakra Productions</span>
                </a>

                <nav class="hidden md:flex items-center gap-1">
                    @foreach ($navLinks as $label => $href)
                        <a href="{{ $href }}"
                           class="inline-flex items-center min-h-[44px] px-4 text-sm font-medium text-brand-100/70 hover:text-white transition-colors">
                            {{ $label }}
                        </a>
                    @endforeach
                    <a href="{{ $anchor('#contact') }}"
                       class="ml-2 inline-flex items-center min-h-[44px] px-5 rounded-md bg-brand-400 text-brand-900 text-xs font-semibold uppercase tracking-widest hover:bg-brand-500 transition-colors">
                        Start a project
                    </a>
                </nav>

                <button type="button" @click="menuOpen = ! menuOpen"
                        class="md:hidden inline-flex items-center justify-center min-h-[44px] min-w-[44px] -mr-2 text-brand-100 hover:text-white"
                        aria-label="Menu" :aria-expanded="menuOpen ? 'true' : 'false'">
                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path x-show="! menuOpen" stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        <path x-show="menuOpen" x-cloak stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <nav x-show="menuOpen" x-cloak @click="menuOpen = false" class="md:hidden pb-4 space-y-1">
                @foreach ($navLinks as $label => $href)
                    <a href="{{ $href }}" class="flex items-center min-h-[44px] px-2 rounded-md text-brand-100/80 hover:bg-white/5 hover:text-white">
                        {{ $label }}
                    </a>
                @endforeach
                <a href="{{ route('login') }}" class="flex items-center min-h-[44px] px-2 rounded-md text-sm text-brand-100/70 hover:bg-white/5 hover:text-white">
                    Staff sign in
                </a>
            </nav>
        </div>
    </header>

    <main id="top">
        {{ $slot }}
    </main>

    <footer class="border-t border-white/10">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="text-xs text-brand-100/40 space-y-1">
                {{-- Where we are, in words: the same places the structured data names. --}}
                <p>Digital marketing &amp; video production studio · {{ \App\Support\Seo::PLACES }}, Tamil Nadu</p>
                <p>&copy; {{ date('Y') }} Chakra Productions. All rights reserved.</p>
            </div>
            <div class="flex items-center gap-6">
                {{-- Meta, Google and the app stores all want to find the privacy
                     policy from the site itself, not only from a pasted URL. --}}
                <a href="{{ route('privacy') }}"
                   class="inline-flex items-center min-h-[44px] text-xs font-semibold uppercase tracking-widest text-brand-100/40 hover:text-brand-200 transition-colors">
                    Privacy
                </a>
                <a href="{{ route('terms') }}"
                   class="inline-flex items-center min-h-[44px] text-xs font-semibold uppercase tracking-widest text-brand-100/40 hover:text-brand-200 transition-colors">
                    Terms
                </a>
                <a href="{{ route('login') }}"
                   class="inline-flex items-center min-h-[44px] text-xs font-semibold uppercase tracking-widest text-brand-100/40 hover:text-brand-200 transition-colors">
                    Staff sign in
                </a>
            </div>
        </div>
    </footer>

    @if ($marketing && config('studio.whatsapp'))
        @include('partials.whatsapp-chat')
    @endif

    @stack('scripts')
</body>
</html>
