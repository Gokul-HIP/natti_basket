@php
    $displayBrand = brand()->name();
    $rawMessage = $message ?? \App\Services\SystemSettingService::DEFAULT_MAINTENANCE_MESSAGE;
    $displayMessage = preg_replace('/\bnaati\s?basket\b/i', $displayBrand, (string) $rawMessage);
    $formattedEndTime = null;

    if (! empty($endTime)) {
        try {
            $parsedEnd = \Carbon\Carbon::parse($endTime, 'Asia/Kolkata');
            $formattedEndTime = $parsedEnd->isToday()
                ? $parsedEnd->format('g:i A')
                : $parsedEnd->format('j M, g:i A');
        } catch (\Throwable) {
            $formattedEndTime = (string) $endTime;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $displayBrand }} maintenance</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }

        .nf-root {
            position: relative;
            overflow: hidden;
            width: 100%;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            padding: 28px 20px 24px;
            background: radial-gradient(520px 420px at 50% -8%, #FFFFFF 0%, rgba(255, 255, 255, 0) 65%), #FAF5EC;
            color: #12301F;
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
        }

        .nf-serif {
            font-family: 'Fraunces', Georgia, serif;
        }

        .nf-brand {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .nf-brand__icon {
            width: 26px;
            height: 26px;
        }

        .nf-brand__name {
            font-size: 23px;
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        .nf-brand__logo {
            display: block;
            height: 44px;
            width: auto;
            max-width: 180px;
            object-fit: contain;
        }

        .nf-main {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 680px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 14px;
        }

        .nf-float {
            width: min(310px, 100%);
            height: auto;
            display: block;
            animation: nf-bob 4.2s ease-in-out infinite;
        }

        .nf-veg {
            transform-box: fill-box;
            transform-origin: 50% 50%;
            animation: nf-drop 9s cubic-bezier(.3, .7, .4, 1) infinite both;
        }

        .nf-gear {
            transform-box: fill-box;
            transform-origin: 50% 50%;
            animation: nf-spin 9s linear infinite;
        }

        .nf-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border-radius: 999px;
            background: #FFF3DC;
            border: 1px solid #F3D9A4;
            color: #6B4200;
            font-size: 11.5px;
            font-weight: 600;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .nf-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #F2A93B;
            display: inline-block;
            animation: nf-pulse 1.8s ease-in-out infinite;
        }

        .nf-heading {
            margin: 0;
            font-size: 32px;
            line-height: 1.1;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: #12301F;
        }

        .nf-message {
            margin: 0;
            max-width: 320px;
            font-size: 16px;
            line-height: 1.55;
            color: #4E6457;
        }

        .nf-bar {
            width: 220px;
            height: 6px;
            border-radius: 3px;
            background: #DDE7DF;
            overflow: hidden;
        }

        .nf-bar span {
            display: block;
            width: 40%;
            height: 100%;
            border-radius: 3px;
            background: #1C5A36;
            animation: nf-slide 2s ease-in-out infinite;
        }

        .nf-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            width: 100%;
            max-width: 360px;
            margin-top: 4px;
        }

        .nf-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            min-height: 48px;
            padding: 12px 22px;
            border-radius: 999px;
            font: 600 16px 'Inter', system-ui, sans-serif;
            text-decoration: none;
            cursor: pointer;
            transition: filter .15s ease, transform .15s ease;
        }

        .nf-btn--primary {
            border: 0;
            background: #12301F;
            color: #FFF8EC;
        }

        .nf-btn--outline {
            border: 1.5px solid #12301F;
            background: transparent;
            color: #12301F;
        }

        .nf-btn:hover {
            filter: brightness(1.12);
            transform: translateY(-1px);
        }

        .nf-btn:focus-visible {
            outline: 3px solid #F2A93B;
            outline-offset: 3px;
        }

        .nf-chips {
            display: flex;
            flex-direction: column;
            gap: 8px;
            width: 100%;
            max-width: 360px;
            margin-top: 2px;
        }

        .nf-chip {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 12px;
            background: #FFFFFF;
            border: 1px solid #E6DECF;
            font-size: 13.5px;
            color: #2B4436;
        }

        .nf-footer {
            position: relative;
            z-index: 1;
            font-size: 12px;
            color: #5A6F62;
            text-align: center;
        }

        .nf-leaf {
            position: absolute;
            pointer-events: none;
            animation: nf-drift 7s ease-in-out infinite alternate;
        }

        .nf-leaf--1 { left: 5%; top: 17%; width: 28px; height: 35px; opacity: .5; animation-delay: -2s; }
        .nf-leaf--2 { right: 6%; top: 23%; width: 30px; height: 38px; opacity: .5; animation-delay: -3s; animation-duration: 8s; }
        .nf-leaf--3 { right: 12%; top: 7%; width: 18px; height: 23px; opacity: .4; animation-delay: -5s; animation-duration: 9s; }
        .nf-leaf--desktop { display: none; }

        @media (min-width: 640px) {
            .nf-root {
                padding: 32px 24px 28px;
                background: radial-gradient(900px 520px at 50% -10%, #FFFFFF 0%, rgba(255, 255, 255, 0) 65%), #FAF5EC;
            }

            .nf-brand { gap: 10px; }
            .nf-brand__icon { width: 30px; height: 30px; }
            .nf-brand__name { font-size: 26px; }
            .nf-brand__logo { height: 56px; max-width: 220px; }

            .nf-main { gap: 16px; }
            .nf-float { width: min(380px, 100%); }

            .nf-pill { padding: 7px 14px; font-size: 12.5px; }
            .nf-dot { width: 8px; height: 8px; }

            .nf-heading { font-size: 46px; line-height: 1.08; }
            .nf-message { max-width: 540px; font-size: 18px; }
            .nf-bar { width: 260px; }

            .nf-actions {
                flex-direction: row;
                flex-wrap: wrap;
                justify-content: center;
                gap: 12px;
                width: auto;
                max-width: none;
            }

            .nf-btn { width: auto; min-height: 0; }
            .nf-btn--primary { padding: 14px 26px; }
            .nf-btn--outline { padding: 13px 24px; }

            .nf-chips {
                flex-direction: row;
                flex-wrap: wrap;
                justify-content: center;
                gap: 10px;
                width: auto;
                max-width: none;
            }

            .nf-chip {
                display: inline-flex;
                padding: 8px 14px;
                font-size: 14px;
            }

            .nf-footer { font-size: 13px; }

            .nf-leaf--1 { left: 8%; top: 20%; width: 36px; height: 45px; }
            .nf-leaf--2 { right: 9%; top: 24%; width: 40px; height: 50px; }
            .nf-leaf--3 { right: 30%; top: 8%; width: 20px; height: 25px; animation-delay: -6s; animation-duration: 10s; }
            .nf-leaf--desktop { display: block; }
        }

        @keyframes nf-drop {
            0% { transform: translateY(-300px) rotate(-14deg); opacity: 0; }
            5% { opacity: 1; }
            15% { transform: translateY(10px) rotate(3deg); }
            19% { transform: translateY(-9px) rotate(-1deg); }
            23% { transform: translateY(0) rotate(0); }
            90% { transform: translateY(0) rotate(0); opacity: 1; }
            97%, 100% { transform: translateY(0) rotate(0); opacity: 0; }
        }

        @keyframes nf-bob {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-6px); }
        }

        @keyframes nf-spin {
            to { transform: rotate(360deg); }
        }

        @keyframes nf-pulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.7); opacity: .45; }
        }

        @keyframes nf-slide {
            0% { transform: translateX(-110%); }
            100% { transform: translateX(280%); }
        }

        @keyframes nf-drift {
            from { transform: translateY(0) rotate(0deg); }
            to { transform: translateY(-16px) rotate(12deg); }
        }

        @media (prefers-reduced-motion: reduce) {
            .nf-veg, .nf-float, .nf-gear, .nf-dot, .nf-bar span, .nf-leaf, .nf-btn {
                animation: none !important;
                transition: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="nf-root">
        {{-- Floating background leaves --}}
        <svg class="nf-leaf nf-leaf--1" aria-hidden="true" viewBox="0 0 24 30">
            <path d="M12 1 C21 8 23 18 12 29 C1 18 3 8 12 1 Z" fill="#3F8F4F"></path>
            <path d="M12 6 V27" stroke="#FAF5EC" stroke-width="1.2" opacity=".6"></path>
        </svg>
        <svg class="nf-leaf nf-leaf--desktop" aria-hidden="true" viewBox="0 0 24 30" style="left:16%;top:62%;width:26px;height:32px;opacity:.45;animation-delay:-4s;animation-duration:9s">
            <path d="M12 1 C21 8 23 18 12 29 C1 18 3 8 12 1 Z" fill="#7FB88A"></path>
            <path d="M12 6 V27" stroke="#FAF5EC" stroke-width="1.2" opacity=".6"></path>
        </svg>
        <svg class="nf-leaf nf-leaf--desktop" aria-hidden="true" viewBox="0 0 24 30" style="left:30%;top:10%;width:22px;height:27px;opacity:.4;animation-delay:-1s;animation-duration:8s">
            <path d="M12 1 C21 8 23 18 12 29 C1 18 3 8 12 1 Z" fill="#F2A93B"></path>
            <path d="M12 6 V27" stroke="#FAF5EC" stroke-width="1.2" opacity=".6"></path>
        </svg>
        <svg class="nf-leaf nf-leaf--2" aria-hidden="true" viewBox="0 0 24 30">
            <path d="M12 1 C21 8 23 18 12 29 C1 18 3 8 12 1 Z" fill="#3F8F4F"></path>
            <path d="M12 6 V27" stroke="#FAF5EC" stroke-width="1.2" opacity=".6"></path>
        </svg>
        <svg class="nf-leaf nf-leaf--desktop" aria-hidden="true" viewBox="0 0 24 30" style="right:17%;top:66%;width:28px;height:35px;opacity:.45;animation-delay:-5s">
            <path d="M12 1 C21 8 23 18 12 29 C1 18 3 8 12 1 Z" fill="#7FB88A"></path>
            <path d="M12 6 V27" stroke="#FAF5EC" stroke-width="1.2" opacity=".6"></path>
        </svg>
        <svg class="nf-leaf nf-leaf--3" aria-hidden="true" viewBox="0 0 24 30">
            <path d="M12 1 C21 8 23 18 12 29 C1 18 3 8 12 1 Z" fill="#F2A93B"></path>
            <path d="M12 6 V27" stroke="#FAF5EC" stroke-width="1.2" opacity=".6"></path>
        </svg>

        {{-- Brand header --}}
        <div class="nf-brand">
            @if ($logoUrl = brand()->logoUrl())
                <img src="{{ $logoUrl }}" alt="{{ $displayBrand }}" class="nf-brand__logo" />
            @else
                <svg class="nf-brand__icon" aria-hidden="true" viewBox="0 0 32 32">
                    <path d="M16 3 C25 9 27 19 16 29 C5 19 7 9 16 3 Z" fill="#1C5A36"></path>
                    <path d="M16 9 V26" stroke="#FAF5EC" stroke-width="1.6" stroke-linecap="round"></path>
                </svg>
                <span class="nf-serif nf-brand__name">{{ $displayBrand }}</span>
            @endif
        </div>

        {{-- Main content --}}
        <div class="nf-main">
            <svg class="nf-float" role="img" aria-label="Fresh vegetables dropping into a basket" viewBox="0 0 460 340">
                <ellipse cx="230" cy="328" rx="150" ry="13" fill="#12301F" opacity="0.12"></ellipse>
                <ellipse cx="230" cy="184" rx="138" ry="15" fill="#7A4F1F"></ellipse>
                <g class="nf-veg" style="animation-delay:0s">
                    <ellipse cx="236" cy="108" rx="15" ry="40" fill="#2F7A41" transform="rotate(-20 236 108)"></ellipse>
                    <ellipse cx="282" cy="108" rx="15" ry="40" fill="#2F7A41" transform="rotate(18 282 108)"></ellipse>
                    <ellipse cx="259" cy="98" rx="16" ry="44" fill="#4FA35F"></ellipse>
                    <path d="M259 70 V150" stroke="#2F7A41" stroke-width="2" opacity=".6"></path>
                    <path d="M259 140 V192" stroke="#E7D9A8" stroke-width="6" stroke-linecap="round"></path>
                </g>
                <g class="nf-veg" style="animation-delay:1.6s">
                    <g transform="rotate(20 326 140)">
                        <path d="M302 106 H350 L326 196 Z" fill="#EE8A2E"></path>
                        <path d="M312 128 H324 M330 150 H342 M318 170 H328" stroke="#D9741A" stroke-width="3" stroke-linecap="round"></path>
                        <path d="M318 106 Q310 80 314 64 Q324 80 326 106 Z" fill="#3F8F4F"></path>
                        <path d="M328 106 Q330 78 342 66 Q344 86 336 106 Z" fill="#2F7A41"></path>
                    </g>
                </g>
                <g class="nf-veg" style="animation-delay:3.2s">
                    <g transform="translate(-252 4)">
                        <path d="M352 146 Q378 152 388 182 Q360 174 348 154 Z" fill="#B8332A"></path>
                        <path d="M352 146 Q348 138 340 138" stroke="#2F7A41" stroke-width="5" stroke-linecap="round" fill="none"></path>
                    </g>
                </g>
                <g class="nf-veg" style="animation-delay:4.8s">
                    <circle cx="154" cy="152" r="29" fill="#9B4E7E"></circle>
                    <path d="M154 124 Q140 152 154 180" stroke="#B76A9A" stroke-width="3" fill="none"></path>
                    <path d="M154 124 Q168 152 154 180" stroke="#B76A9A" stroke-width="3" fill="none"></path>
                    <path d="M154 124 Q150 108 154 96 Q158 108 154 124 Z" fill="#C9A27A"></path>
                    <ellipse cx="144" cy="140" rx="6" ry="4" fill="#FFFFFF" opacity=".25"></ellipse>
                </g>
                <g class="nf-veg" style="animation-delay:6.4s">
                    <circle cx="216" cy="140" r="35" fill="#D9473A"></circle>
                    <ellipse cx="203" cy="124" rx="10" ry="6" fill="#FFFFFF" opacity=".3" transform="rotate(-30 203 124)"></ellipse>
                    <path d="M216 108 l7 9 l10 -4 l-5 10 l9 7 l-11 1 l-4 10 l-6 -9 l-10 4 l4 -10 l-9 -7 l11 -1 z" fill="#2F7A41"></path>
                </g>
                <clipPath id="nf-bk">
                    <path d="M90 182 H370 L340 296 Q338 308 324 308 H136 Q122 308 120 296 Z"></path>
                </clipPath>
                <path d="M90 182 H370 L340 296 Q338 308 324 308 H136 Q122 308 120 296 Z" fill="#C99556"></path>
                <g clip-path="url(#nf-bk)" stroke="#A97738" fill="none">
                    <path d="M80 208 H380 M80 234 H380 M80 260 H380 M80 286 H380" stroke-width="3" opacity=".55"></path>
                    <path d="M120 182 V310 M154 182 V310 M188 182 V310 M222 182 V310 M256 182 V310 M290 182 V310 M324 182 V310 M358 182 V310" stroke-width="2" opacity=".35"></path>
                </g>
                <rect x="78" y="170" width="304" height="22" rx="11" fill="#B5843F"></rect>
                <rect x="84" y="174" width="292" height="5" rx="2.5" fill="#D9AD6C" opacity=".7"></rect>
                <g transform="translate(404 58)">
                    <g class="nf-gear">
                        <circle cx="0" cy="0" r="11" fill="#F2A93B"></circle>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(45)"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(90)"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(135)"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(180)"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(225)"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(270)"></rect>
                        <rect x="-3" y="-17" width="6" height="8" rx="1.5" fill="#F2A93B" transform="rotate(315)"></rect>
                        <circle cx="0" cy="0" r="4.5" fill="#FAF5EC"></circle>
                    </g>
                </g>
            </svg>

            <div class="nf-pill">
                <span class="nf-dot"></span>
                Scheduled maintenance
            </div>

            <h1 class="nf-serif nf-heading">We're restocking the shelves</h1>

            <p class="nf-message">{{ $displayMessage }}</p>

            <div class="nf-bar" role="progressbar" aria-label="Maintenance in progress">
                <span></span>
            </div>

            <div class="nf-actions">
                <button type="button" class="nf-btn nf-btn--primary" onclick="window.location.reload()">
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#FFF8EC" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 11a8 8 0 1 0-2.3 5.7"></path>
                        <path d="M20 4v7h-7"></path>
                    </svg>
                    Check again
                </button>
                <a href="https://wa.me/" target="_blank" rel="noopener noreferrer" class="nf-btn nf-btn--outline">
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#12301F" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 12a8 8 0 0 1-11.7 7L4 20l1.1-4.2A8 8 0 1 1 21 12z"></path>
                    </svg>
                    Message us on WhatsApp
                </a>
            </div>

            <div class="nf-chips">
                @if ($formattedEndTime !== null)
                    <span class="nf-chip">
                        <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#1C5A36" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="M12 7v5l3 2"></path>
                        </svg>
                        Expected back by {{ $formattedEndTime }}
                    </span>
                @endif
                <span class="nf-chip">
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#1C5A36" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"></path>
                        <path d="M8.5 12l2.5 2.5L16 9.5"></path>
                    </svg>
                    Your cart and placed orders are safe
                </span>
            </div>
        </div>

        <div class="nf-footer">Direct from Karnataka partner farms · &copy; {{ $displayBrand }}</div>
    </div>
</body>
</html>
