<!DOCTYPE html>
<html lang="en">
<head>
    @php
        $canonicalUrl = url()->current();
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Questify Imprint</title>
    <meta name="description" content="Imprint and legal contact details for Questify.">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg: #f5f1ea;
            --surface: #fffdf9;
            --line: #d8ccb8;
            --text: #182128;
            --muted: #4d5c68;
            --accent: #006972;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Manrope', sans-serif;
            background: var(--bg);
            color: var(--text);
        }

        .container {
            width: min(900px, calc(100% - 2rem));
            margin: 2.3rem auto;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: clamp(1.2rem, 3vw, 2rem);
            box-shadow: 0 14px 28px rgba(24, 33, 40, 0.09);
        }

        h1,
        h2 {
            font-family: 'Sora', sans-serif;
            margin: 0;
        }

        h1 {
            font-size: clamp(1.65rem, 4vw, 2.35rem);
            line-height: 1.15;
        }

        h2 {
            margin-top: 1.6rem;
            font-size: 1.05rem;
        }

        p,
        li {
            color: var(--muted);
            line-height: 1.75;
            font-size: 0.97rem;
        }

        .meta {
            margin-top: 0.7rem;
            color: #5a6772;
            font-size: 0.9rem;
        }

        .actions {
            margin-top: 1.5rem;
            display: flex;
            flex-wrap: wrap;
            gap: 0.8rem;
        }

        .btn {
            border: 1px solid var(--line);
            border-radius: 999px;
            padding: 0.62rem 1rem;
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--text);
            background: #fff;
            text-decoration: none;
        }

        a {
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
        }

        a:hover,
        a:focus-visible {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<main class="container">
    <h1>Questify Imprint</h1>
    <p class="meta">Last updated: March 8, 2026</p>

    <p>
        This page provides legal and contact information for Questify.
    </p>

    <h2>Provider</h2>
    <p>
        LJZ Apps<br>
        Email: <a href="mailto:support@ljzapps.app">support@ljzapps.app</a>
    </p>

    <h2>Responsibility for content</h2>
    <p>
        We are responsible for our own content on this website under applicable law.
    </p>

    <h2>Notice for legal inquiries</h2>
    <p>
        For legal notices, account safety concerns, or formal requests, contact
        <a href="mailto:support@ljzapps.app">support@ljzapps.app</a>.
    </p>

    <h2>Related documents</h2>
    <p>
        Please also review our <a href="{{ route('legal.privacy') }}">Privacy Policy</a>.
    </p>

    <div class="actions">
        <a class="btn" href="{{ url('/') }}">Back to Home</a>
        <a class="btn" href="{{ route('legal.privacy') }}">Open Privacy Policy</a>
    </div>
</main>
</body>
</html>
