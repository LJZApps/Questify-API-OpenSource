<!DOCTYPE html>
<html lang="en">
<head>
    @php
        $canonicalUrl = url()->current();
        $appName = config('app.name', 'Questify');
        $description = 'Questify is a calm, modern companion for people who want to move forward with intention, clarity, and consistency.';
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Questify | Focused Progress, Without Noise</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $appName }}">
    <meta property="og:title" content="Questify | Focused Progress, Without Noise">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:image" content="{{ asset('brand/questify-logo.png') }}">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg: #f4efe7;
            --surface: #fffdf9;
            --surface-alt: #ebe2d2;
            --text: #182128;
            --muted: #4a5966;
            --accent: #006972;
            --accent-strong: #004a51;
            --teal: #006972;
            --line: #d4c8b3;
            --shadow: 0 16px 45px rgba(24, 33, 40, 0.12);
            --radius: 20px;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            background: var(--bg);
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            overflow-x: hidden;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        .bg-glow {
            position: fixed;
            inset: 0;
            pointer-events: none;
            background:
                radial-gradient(560px 360px at 9% 4%, rgba(0, 105, 114, 0.22), transparent 70%),
                radial-gradient(500px 320px at 90% 10%, rgba(0, 74, 81, 0.19), transparent 72%),
                radial-gradient(460px 340px at 58% 82%, rgba(0, 105, 114, 0.12), transparent 75%);
            z-index: -1;
        }

        .container {
            width: min(1080px, calc(100% - 2.4rem));
            margin: 0 auto;
        }

        .site-header {
            position: sticky;
            top: 0;
            backdrop-filter: blur(10px);
            background: rgba(244, 239, 231, 0.88);
            border-bottom: 1px solid rgba(24, 33, 40, 0.08);
            z-index: 40;
        }

        .site-header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.95rem 0;
            gap: 1rem;
        }

        .brand {
            font-family: 'Sora', sans-serif;
            font-size: 1.08rem;
            letter-spacing: 0.03em;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
        }

        .brand-mark {
            width: 2rem;
            height: 2rem;
            border-radius: 0.58rem;
            overflow: hidden;
            flex: 0 0 auto;
            border: 1px solid rgba(0, 105, 114, 0.22);
            box-shadow: 0 10px 20px rgba(24, 33, 40, 0.2);
        }

        .brand-mark img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .header-links {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            font-size: 0.93rem;
            color: var(--muted);
        }

        .header-links a {
            padding: 0.35rem 0.45rem;
            border-radius: 8px;
            transition: color 180ms ease, background-color 180ms ease;
        }

        .header-links a:hover,
        .header-links a:focus-visible {
            color: var(--text);
            background: rgba(0, 105, 114, 0.1);
            outline: none;
        }

        .header-links .privacy-link {
            color: var(--teal);
            font-weight: 600;
        }

        .hero {
            padding: 5rem 0 3rem;
            display: grid;
            grid-template-columns: 1.2fr 0.8fr;
            gap: 2rem;
            align-items: center;
        }

        .kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            font-size: 0.8rem;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--teal);
            background: rgba(0, 105, 114, 0.12);
            font-weight: 700;
            margin-bottom: 1.1rem;
        }

        .hero h1 {
            font-family: 'Sora', sans-serif;
            font-size: clamp(2rem, 6vw, 3.6rem);
            line-height: 1.08;
            margin: 0;
            letter-spacing: -0.02em;
            max-width: 14ch;
        }

        .hero p {
            margin: 1.15rem 0 0;
            font-size: clamp(1.02rem, 2vw, 1.16rem);
            line-height: 1.72;
            color: var(--muted);
            max-width: 53ch;
        }

        .cta-row {
            margin-top: 1.8rem;
            display: flex;
            align-items: center;
            gap: 0.95rem;
            flex-wrap: wrap;
        }

        .button-main,
        .button-ghost {
            border-radius: 999px;
            padding: 0.86rem 1.35rem;
            font-weight: 700;
            font-size: 0.95rem;
            transition: transform 220ms ease, box-shadow 220ms ease, background-color 220ms ease;
        }

        .button-main {
            color: #fff;
            background: linear-gradient(145deg, var(--accent), var(--accent-strong));
            box-shadow: 0 14px 28px rgba(0, 74, 81, 0.35);
        }

        .button-main:hover,
        .button-main:focus-visible {
            transform: translateY(-2px);
            box-shadow: 0 18px 28px rgba(0, 74, 81, 0.4);
            outline: none;
        }

        .button-ghost {
            color: var(--text);
            border: 1px solid var(--line);
            background: rgba(255, 255, 255, 0.65);
        }

        .button-ghost:hover,
        .button-ghost:focus-visible {
            transform: translateY(-2px);
            outline: none;
            background: rgba(255, 255, 255, 0.95);
        }

        .hero-card {
            border: 1px solid var(--line);
            background: linear-gradient(160deg, rgba(255, 255, 255, 0.93), rgba(235, 226, 210, 0.65));
            border-radius: var(--radius);
            padding: 1.3rem;
            box-shadow: var(--shadow);
            display: grid;
            gap: 0.95rem;
        }

        .hero-card h2 {
            margin: 0;
            font-family: 'Sora', sans-serif;
            font-size: 1.05rem;
            line-height: 1.4;
        }

        .hero-card p {
            margin: 0;
            color: var(--muted);
            line-height: 1.55;
            font-size: 0.95rem;
        }

        .pill-row {
            display: flex;
            gap: 0.55rem;
            flex-wrap: wrap;
            margin-top: 0.2rem;
        }

        .pill {
            font-size: 0.77rem;
            padding: 0.28rem 0.6rem;
            border: 1px solid rgba(24, 33, 40, 0.15);
            border-radius: 999px;
            color: #33424e;
            background: rgba(255, 255, 255, 0.75);
        }

        .section {
            margin-top: 1rem;
            padding: 1.8rem;
            border-radius: var(--radius);
            border: 1px solid var(--line);
            background: var(--surface);
            box-shadow: 0 14px 30px rgba(24, 33, 40, 0.08);
        }

        .section h3 {
            margin: 0;
            font-family: 'Sora', sans-serif;
            font-size: clamp(1.45rem, 3.5vw, 2rem);
            letter-spacing: -0.01em;
        }

        .section p {
            margin: 1rem 0 0;
            color: var(--muted);
            line-height: 1.75;
            max-width: 70ch;
        }

        .principles {
            margin-top: 1.1rem;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.9rem;
        }

        .principle {
            border-radius: 14px;
            border: 1px solid var(--line);
            background: var(--surface-alt);
            padding: 0.95rem;
        }

        .principle strong {
            font-size: 0.95rem;
            display: block;
            font-family: 'Sora', sans-serif;
        }

        .principle span {
            margin-top: 0.45rem;
            display: block;
            font-size: 0.88rem;
            color: var(--muted);
            line-height: 1.5;
        }

        .cta-block {
            margin-top: 1.35rem;
            border-radius: var(--radius);
            padding: 1.25rem;
            border: 1px solid rgba(0, 105, 114, 0.35);
            background: linear-gradient(160deg, rgba(0, 105, 114, 0.12), rgba(0, 74, 81, 0.08));
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .cta-block p {
            margin: 0;
            color: #2b3a46;
        }

        footer {
            margin: 2.8rem 0 2rem;
            border-top: 1px solid rgba(24, 33, 40, 0.12);
            padding-top: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.8rem;
            flex-wrap: wrap;
            color: #52606b;
            font-size: 0.9rem;
        }

        .footer-links {
            display: inline-flex;
            gap: 1rem;
        }

        .footer-links a {
            color: var(--teal);
            font-weight: 600;
        }

        .motion-up {
            opacity: 0;
            transform: translateY(24px);
            animation: rise 700ms cubic-bezier(0.21, 1, 0.35, 1) forwards;
        }

        .delay-1 { animation-delay: 70ms; }
        .delay-2 { animation-delay: 140ms; }
        .delay-3 { animation-delay: 220ms; }

        @keyframes rise {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 960px) {
            .hero {
                grid-template-columns: 1fr;
                padding-top: 4rem;
            }

            .hero h1 {
                max-width: 100%;
            }

            .principles {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 640px) {
            .site-header {
                position: static;
                backdrop-filter: none;
                background: rgba(244, 239, 231, 0.97);
            }

            .site-header-inner {
                flex-direction: column;
                align-items: flex-start;
            }

            .header-links {
                width: 100%;
                flex-wrap: wrap;
                gap: 0.6rem;
            }

            .header-links a {
                padding: 0.25rem 0.2rem;
            }

            .section {
                padding: 1.2rem;
            }

            .cta-block {
                padding: 1rem;
            }

            .button-main,
            .button-ghost {
                width: 100%;
                text-align: center;
                justify-content: center;
                display: inline-flex;
            }

            .cta-row {
                width: 100%;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            * {
                animation: none !important;
                transition: none !important;
                scroll-behavior: auto !important;
            }

            .motion-up {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
<div class="bg-glow" aria-hidden="true"></div>
<header class="site-header">
    <div class="container site-header-inner">
        <a href="/" class="brand" aria-label="Questify Home">
            <span class="brand-mark"><img src="{{ asset('brand/questify-logo.png') }}" alt="Questify logo"></span>
            <span>Questify</span>
        </a>
        <nav class="header-links" aria-label="Primary">
            <a href="#about">About</a>
            <a href="{{ route('legal.privacy') }}" class="privacy-link">Privacy</a>
            <a href="{{ route('legal.imprint') }}">Imprint</a>
            <a href="https://play.google.com/store/apps/details?id=de.ljz.questify" target="_blank" rel="noopener noreferrer">Download App</a>
        </nav>
    </div>
</header>

<main class="container">
    <section class="hero" aria-labelledby="hero-title">
        <div class="motion-up">
            <div class="kicker">Modern progress companion</div>
            <h1 id="hero-title">Questify is where focused people build real momentum.</h1>
            <p>
                Questify helps you stay close to what matters, without turning your day into noise.
                It is built for people who want meaningful progress with a clear head and a steady rhythm.
            </p>
            <div class="cta-row">
                <a
                    class="button-main"
                    href="https://play.google.com/store/apps/details?id=de.ljz.questify"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Download on Google Play
                </a>
                <a class="button-ghost" href="#about">Learn what Questify is</a>
            </div>
        </div>

        <aside class="hero-card motion-up delay-2" aria-label="Questify positioning">
            <h2>A calm place to move forward with intention.</h2>
            <p>
                Questify is not about hype or overload. It gives your personal progress a clear frame,
                so your attention stays on what creates real change.
            </p>
            <div class="pill-row" aria-hidden="true">
                <span class="pill">Intentional</span>
                <span class="pill">Clear</span>
                <span class="pill">Consistent</span>
            </div>
        </aside>
    </section>

    <section id="about" class="section motion-up delay-1" aria-labelledby="about-title">
        <h3 id="about-title">About Questify</h3>
        <p>
            Questify is a modern mindset for everyday progress. It is designed for students, builders, creators,
            and professionals who prefer depth over distraction. The goal is simple: help you keep direction,
            preserve focus, and make progress that compounds over time.
        </p>
        <p>
            Instead of chasing endless stimulation, Questify supports a grounded pace. You choose what matters,
            commit to it, and keep moving. That is the core idea behind Questify.
        </p>

        <div class="principles">
            <article class="principle">
                <strong>Clarity first</strong>
                <span>Know what deserves your attention and let the rest stay quiet.</span>
            </article>
            <article class="principle">
                <strong>Steady momentum</strong>
                <span>Build progress through consistent action, not short bursts of pressure.</span>
            </article>
            <article class="principle">
                <strong>Meaningful direction</strong>
                <span>Move toward goals that matter to you, not whatever is loudest today.</span>
            </article>
        </div>

        <div class="cta-block">
            <p>
                Ready to experience Questify? Download the Android app and start with a cleaner, more intentional flow.
            </p>
            <a
                class="button-main"
                href="https://play.google.com/store/apps/details?id=de.ljz.questify"
                target="_blank"
                rel="noopener noreferrer"
            >
                Open Google Play
            </a>
        </div>
    </section>

    <footer>
        <span>Questify, by LJZ Apps. Need help? <a href="mailto:support@ljzapps.app">support@ljzapps.app</a></span>
        <span class="footer-links">
            <a href="{{ route('legal.privacy') }}">Privacy</a>
            <a href="{{ route('legal.imprint') }}">Imprint</a>
        </span>
    </footer>
</main>
</body>
</html>
