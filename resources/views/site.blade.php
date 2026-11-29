<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $businessName }}</title>
        <meta name="description" content="{{ \Illuminate\Support\Str::limit($content['hero']['subheadline'] ?? $details['city'], 150) }}">
        <link rel="icon" href="/favicon.ico" sizes="any">

        <style>
            :root {
                --ink: #191512;
                --ink-soft: #3a322c;
                --muted: #6f655c;
                --paper: #faf7f2;
                --line: #e5dccf;
                --accent: #a4471f;
            }

            *,
            *::before,
            *::after {
                box-sizing: border-box;
            }

            html {
                scroll-behavior: smooth;
                -webkit-text-size-adjust: 100%;
            }

            body {
                margin: 0;
                background: var(--paper);
                color: var(--ink);
                font-family: 'Instrument Sans', ui-sans-serif, system-ui, -apple-system,
                    'Segoe UI', sans-serif;
                font-size: 17px;
                line-height: 1.55;
                -webkit-font-smoothing: antialiased;
            }

            ::selection {
                background: var(--ink);
                color: var(--paper);
            }

            .page {
                max-width: 1040px;
                margin: 0 auto;
                padding: 0 clamp(20px, 5vw, 40px);
            }

            .top {
                position: sticky;
                top: 0;
                z-index: 10;
                display: flex;
                align-items: baseline;
                justify-content: space-between;
                gap: 24px;
                padding: 22px 0;
                border-bottom: 1px solid var(--line);
                background: color-mix(in srgb, var(--paper) 90%, transparent);
                backdrop-filter: blur(10px);
            }

            .brand {
                font-family: Georgia, 'Times New Roman', serif;
                font-size: 1.05rem;
                letter-spacing: -0.01em;
                color: inherit;
                text-decoration: none;
            }

            .top nav {
                display: flex;
                gap: 22px;
            }

            .top nav a {
                font-size: 0.72rem;
                letter-spacing: 0.16em;
                text-transform: uppercase;
                color: var(--muted);
                text-decoration: none;
            }

            .top nav a:hover {
                color: var(--accent);
            }

            h1,
            h2,
            h3 {
                margin: 0;
                font-family: Georgia, 'Times New Roman', serif;
                font-weight: 400;
                letter-spacing: -0.02em;
                line-height: 1.06;
            }

            .hero {
                padding: clamp(72px, 13vw, 148px) 0 clamp(64px, 9vw, 112px);
            }

            .hero h1 {
                max-width: 15ch;
                font-size: clamp(2.7rem, 7.6vw, 5.2rem);
            }

            .lede {
                max-width: 46ch;
                margin: 28px 0 0;
                font-size: clamp(1rem, 1.5vw, 1.15rem);
                color: var(--muted);
            }

            .button {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                margin-top: 38px;
                padding: 14px 26px;
                border-radius: 999px;
                background: var(--ink);
                color: var(--paper);
                font-size: 0.85rem;
                letter-spacing: 0.03em;
                text-decoration: none;
                transition: background 160ms ease, transform 160ms ease;
            }

            .button:hover {
                background: var(--accent);
                transform: translateY(-1px);
            }

            .button::after {
                content: '\2192';
                font-size: 1rem;
                line-height: 1;
            }

            section {
                padding: clamp(56px, 8vw, 96px) 0;
                border-top: 1px solid var(--line);
            }

            .eyebrow {
                margin: 0 0 20px;
                font-size: 0.7rem;
                letter-spacing: 0.2em;
                text-transform: uppercase;
                color: var(--accent);
            }

            .about h2,
            .services h2,
            .contact h2 {
                font-size: clamp(1.9rem, 3.6vw, 2.8rem);
                max-width: 20ch;
            }

            .about .body {
                max-width: 62ch;
                margin: 26px 0 0;
                font-size: 1.06rem;
                color: var(--ink-soft);
                white-space: pre-line;
            }

            .services ul {
                margin: 40px 0 0;
                padding: 0;
                list-style: none;
                border-bottom: 1px solid var(--line);
            }

            .services li {
                display: grid;
                grid-template-columns: 56px minmax(0, 1fr);
                gap: 20px;
                padding: 26px 0;
                border-top: 1px solid var(--line);
            }

            .services .num {
                padding-top: 8px;
                font-family: Georgia, 'Times New Roman', serif;
                font-size: 0.85rem;
                font-variant-numeric: tabular-nums;
                color: var(--accent);
            }

            .services h3 {
                font-size: clamp(1.2rem, 2.2vw, 1.45rem);
            }

            .services p {
                max-width: 58ch;
                margin: 8px 0 0;
                font-size: 0.98rem;
                color: var(--muted);
            }

            .contact-grid {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                gap: clamp(32px, 6vw, 72px);
                margin-top: 40px;
            }

            .contact .intro {
                max-width: 40ch;
                margin: 0;
                font-size: 1rem;
                color: var(--ink-soft);
                white-space: pre-line;
            }

            dl {
                display: grid;
                gap: 20px;
                margin: 0;
            }

            dt {
                font-size: 0.7rem;
                letter-spacing: 0.16em;
                text-transform: uppercase;
                color: var(--muted);
            }

            dd {
                margin: 6px 0 0;
                font-size: 1rem;
                color: var(--ink);
            }

            dd a {
                color: inherit;
                text-decoration: none;
                border-bottom: 1px solid var(--line);
            }

            dd a:hover {
                border-color: var(--accent);
                color: var(--accent);
            }

            .social {
                display: flex;
                flex-wrap: wrap;
                gap: 14px;
                margin: 0;
                padding: 0;
                list-style: none;
            }

            footer {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                gap: 12px;
                padding: 40px 0 56px;
                border-top: 1px solid var(--line);
                font-size: 0.78rem;
                color: var(--muted);
            }

            @media (max-width: 680px) {
                .contact-grid {
                    grid-template-columns: minmax(0, 1fr);
                }

                .top nav {
                    gap: 16px;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                html {
                    scroll-behavior: auto;
                }

                .button {
                    transition: none;
                }
            }
        </style>

        @vite(['resources/js/public/site.ts'])
    </head>
    <body>
        <div class="page">
            <header class="top">
                <a class="brand" href="#top">{{ $businessName }}</a>
                <nav>
                    @if ($content['about'])
                        <a href="#about">About</a>
                    @endif
                    @if ($content['services'])
                        <a href="#services">Services</a>
                    @endif
                    @if ($content['contact'])
                        <a href="#contact">Contact</a>
                    @endif
                </nav>
            </header>

            <main id="top">
                @if ($content['hero'])
                    <section class="hero" data-reveal>
                        <h1 data-reveal-item>{{ $content['hero']['headline'] }}</h1>
                        @if ($content['hero']['subheadline'] !== '')
                            <p class="lede" data-reveal-item>{{ $content['hero']['subheadline'] }}</p>
                        @endif
                        @if ($content['contact'])
                            <a class="button" href="#contact" data-reveal-item>
                                {{ $content['hero']['cta'] !== '' ? $content['hero']['cta'] : 'Get in touch' }}
                            </a>
                        @endif
                    </section>
                @endif

                @if ($content['about'])
                    <section class="about" id="about" data-reveal>
                        <p class="eyebrow" data-reveal-item>About</p>
                        <h2 data-reveal-item>{{ $content['about']['heading'] }}</h2>
                        <p class="body" data-reveal-item>{{ $content['about']['body'] }}</p>
                    </section>
                @endif

                @if ($content['services'])
                    <section class="services" id="services" data-reveal>
                        <p class="eyebrow" data-reveal-item>What we offer</p>
                        <h2 data-reveal-item>{{ $content['services']['heading'] }}</h2>
                        <ul>
                            @foreach ($content['services']['items'] as $index => $item)
                                <li data-reveal-item>
                                    <span class="num">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                    <div>
                                        <h3>{{ $item['title'] }}</h3>
                                        @if ($item['description'] !== '')
                                            <p>{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($content['contact'])
                    <section class="contact" id="contact" data-reveal>
                        <p class="eyebrow" data-reveal-item>Contact</p>
                        <h2 data-reveal-item>{{ $content['contact']['heading'] }}</h2>

                        <div class="contact-grid">
                            @if ($content['contact']['intro'] !== '')
                                <p class="intro" data-reveal-item>{{ $content['contact']['intro'] }}</p>
                            @else
                                <span></span>
                            @endif

                            <dl data-reveal-item>
                                @if ($details['address'])
                                    <div>
                                        <dt>Address</dt>
                                        <dd>{{ $details['address'] }}</dd>
                                    </div>
                                @endif
                                @if ($details['phone'])
                                    <div>
                                        <dt>Phone</dt>
                                        <dd>{{ $details['phone'] }}</dd>
                                    </div>
                                @endif
                                @if ($details['email'])
                                    <div>
                                        <dt>Email</dt>
                                        <dd>
                                            <a href="mailto:{{ $details['email'] }}">{{ $details['email'] }}</a>
                                        </dd>
                                    </div>
                                @endif
                                @if ($details['hours'])
                                    <div>
                                        <dt>Opening hours</dt>
                                        <dd>{{ $details['hours'] }}</dd>
                                    </div>
                                @endif
                                @if ($details['social'] !== [])
                                    <div>
                                        <dt>Elsewhere</dt>
                                        <dd>
                                            <ul class="social">
                                                @foreach ($details['social'] as $index => $url)
                                                    <li>
                                                        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer">Link {{ $index + 1 }}</a>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </dd>
                                    </div>
                                @endif
                            </dl>
                        </div>
                    </section>
                @endif
            </main>

            <footer>
                <span>{{ $businessName }}</span>
                <span>{{ $details['city'] }} &middot; {{ date('Y') }}</span>
            </footer>
        </div>
    </body>
</html>
