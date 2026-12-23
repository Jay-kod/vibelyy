<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Pikit connects customers, pickup depots, and vetted riders for reliable goods collection and delivery.">
    <title>Pikit — Reliable goods collection and delivery</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #0f172a;
            --muted: #475569;
            --brand: #047857;
            --brand-dark: #065f46;
            --soft: #ecfdf5;
            --line: #dbe5df;
            --surface: #ffffff;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f8fafc;
            color: var(--ink);
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            line-height: 1.5;
        }
        a { color: inherit; }
        .page {
            min-height: 100vh;
            overflow: hidden;
        }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: min(1120px, calc(100% - 2rem));
            margin: 0 auto;
            padding: 1rem 0;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: .65rem;
            font-weight: 800;
            text-decoration: none;
        }
        .brand img { width: 42px; height: 42px; }
        .hero {
            display: grid;
            grid-template-columns: 1.1fr .9fr;
            align-items: center;
            gap: 3.5rem;
            width: min(1120px, calc(100% - 2rem));
            margin: 0 auto;
            padding: 4.5rem 0 5.5rem;
        }
        .kicker {
            margin: 0 0 .75rem;
            color: var(--brand);
            font-size: .75rem;
            font-weight: 800;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        h1 {
            max-width: 760px;
            margin: 0;
            font-size: clamp(2.5rem, 7vw, 5.25rem);
            line-height: .98;
            letter-spacing: -.055em;
        }
        .lead {
            max-width: 650px;
            margin: 1.35rem 0 0;
            color: var(--muted);
            font-size: clamp(1rem, 2vw, 1.2rem);
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: .75rem;
            margin-top: 2rem;
        }
        .button {
            display: inline-flex;
            min-height: 52px;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            padding: .85rem 1.25rem;
            font-weight: 800;
            text-decoration: none;
        }
        .button-primary {
            background: var(--brand);
            color: #fff;
            box-shadow: 0 14px 32px rgba(4, 120, 87, .22);
        }
        .button-secondary {
            border: 1px solid var(--line);
            background: var(--surface);
            color: var(--ink);
        }
        .button-disabled {
            border: 1px solid var(--line);
            background: #e2e8f0;
            color: #64748b;
            cursor: not-allowed;
            font-family: inherit;
            font-size: .95rem;
            opacity: .8;
        }
        .version-note {
            max-width: 650px;
            margin: .85rem 0 0;
            color: var(--muted);
            font-size: .875rem;
        }
        .phone-card {
            border: 1px solid var(--line);
            border-radius: 28px;
            background: linear-gradient(145deg, #ffffff, #ecfdf5);
            padding: 1.25rem;
            box-shadow: 0 24px 64px rgba(15, 23, 42, .12);
        }
        .phone-card-inner {
            border-radius: 20px;
            background: var(--brand-dark);
            padding: 2rem 1.5rem;
            color: #fff;
        }
        .phone-card strong {
            display: block;
            font-size: 1.35rem;
        }
        .phone-card p {
            margin: .65rem 0 0;
            color: #d1fae5;
        }
        .section {
            background: var(--surface);
            border-top: 1px solid var(--line);
            border-bottom: 1px solid var(--line);
        }
        .section-inner {
            width: min(1120px, calc(100% - 2rem));
            margin: 0 auto;
            padding: 4.5rem 0;
        }
        h2 {
            margin: 0;
            font-size: clamp(1.8rem, 4vw, 3rem);
            letter-spacing: -.035em;
        }
        .section-lead {
            max-width: 700px;
            margin: .8rem 0 0;
            color: var(--muted);
        }
        .features {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-top: 2rem;
        }
        .feature {
            border: 1px solid var(--line);
            border-radius: 20px;
            background: #fff;
            padding: 1.25rem;
        }
        .feature strong { display: block; }
        .feature p { margin: .45rem 0 0; color: var(--muted); font-size: .94rem; }
        .install {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.25rem;
            margin-top: 2rem;
        }
        .step {
            border-radius: 20px;
            background: var(--soft);
            padding: 1.25rem;
        }
        .step span {
            display: inline-grid;
            width: 32px;
            height: 32px;
            place-items: center;
            border-radius: 50%;
            background: var(--brand);
            color: #fff;
            font-weight: 800;
        }
        .step strong { display: block; margin-top: .75rem; }
        .step p { margin: .35rem 0 0; color: var(--muted); font-size: .94rem; }
        footer {
            width: min(1120px, calc(100% - 2rem));
            margin: 0 auto;
            padding: 2rem 0;
            color: var(--muted);
            font-size: .875rem;
        }
        @media (max-width: 760px) {
            .hero { grid-template-columns: 1fr; gap: 2rem; padding: 3rem 0; }
            .features, .install { grid-template-columns: 1fr; }
            .phone-card { max-width: 480px; }
        }
    </style>
</head>
<body>
<div class="page">
    <header class="topbar">
        <a class="brand" href="/">
            <img src="/pikit-mark.svg" alt="">
            <span>Pikit</span>
        </a>
    </header>

    <main>
        <section class="hero">
            <div>
                <p class="kicker">Pikit Android app</p>
                <h1>Reliable goods collection, from pickup to destination.</h1>
                <p class="lead">Request a pickup, choose a speed and package size, track the delivery, and stay informed at every step.</p>
                <div class="actions">
                    <a class="button button-primary" href="/downloads/pikit.apk" aria-label="Download current Pikit version 1.0.4">Download current version 1.0.4</a>
                    <button class="button button-disabled" type="button" disabled aria-label="Previous version 1.0.3 is unavailable">Previous version 1.0.3 · unavailable</button>
                    <a class="button button-secondary" href="/login">Open browser preview</a>
                </div>
                <p class="version-note">Check Profile → App version in your installed app. If it is older than 1.0.4, download the current version above. The previous version is shown for comparison and is unavailable to download.</p>
            </div>
            <aside class="phone-card">
                <div class="phone-card-inner">
                    <strong>Built for everyday delivery</strong>
                    <p>Simple request flow, live price estimates, delivery tracking, and essential notifications.</p>
                </div>
            </aside>
        </section>

        <section class="section">
            <div class="section-inner">
                <p class="kicker">Why Pikit</p>
                <h2>Everything needed for a clear delivery request.</h2>
                <p class="section-lead">Pikit keeps the pickup, destination, pricing, and delivery status in one focused mobile experience.</p>
                <div class="features">
                    <article class="feature"><strong>Live price estimate</strong><p>See the route, distance, speed, and package fees before requesting.</p></article>
                    <article class="feature"><strong>Clear delivery progress</strong><p>Follow the request from pickup through arrival and completion.</p></article>
                    <article class="feature"><strong>Essential notifications</strong><p>Receive updates about payments, assignments, delivery changes, and issues.</p></article>
                </div>
            </div>
        </section>

        <section class="section">
            <div class="section-inner">
                <p class="kicker">Install</p>
                <h2>Download and install the Android app.</h2>
                <div class="install">
                    <article class="step"><span>1</span><strong>Download Pikit</strong><p>Download current version 1.0.4 and save the APK to your Android device.</p></article>
                    <article class="step"><span>2</span><strong>Allow this APK</strong><p>If Android asks, allow installation from this browser or file manager, then open Pikit.</p></article>
                </div>
            </div>
        </section>
    </main>

    <footer>
        Pikit · Goods collection and delivery for supported locations.
    </footer>
</div>
</body>
</html>
