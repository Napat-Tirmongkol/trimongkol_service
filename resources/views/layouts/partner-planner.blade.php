@php
    $theme = isset($profile) && $profile ? $profile->themeTokens() : \App\Models\PartnerPlanner\PlannerProfile::THEMES['blossom'];
    $titleText = isset($profile) && $profile ? $profile->planner_title : 'My Sweet Daily Planner';
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Standalone Partner PWA Manifest --}}
    <link rel="manifest" href="{{ route('partner-planner.manifest') }}">
    <meta name="theme-color" content="{{ $theme['accent'] }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Planner">
    <link rel="apple-touch-icon" href="/planner-apple-touch-icon.png">
    <link rel="icon" type="image/png" href="/planner-icon-192.png">

    <title>{{ $titleText }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Thai:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    <style>
        :root {
            --pp-bg: {{ $theme['bg'] }};
            --pp-surface: {{ $theme['surface'] }};
            --pp-surface-soft: {{ $theme['surface_soft'] }};
            --pp-border: {{ $theme['border'] }};
            --pp-accent: {{ $theme['accent'] }};
            --pp-accent-hover: {{ $theme['accent_hover'] }};
            --pp-accent-soft: {{ $theme['accent_soft'] }};
            --pp-accent-text: {{ $theme['accent_text'] }};
            --pp-secondary-soft: {{ $theme['secondary_soft'] }};
            --pp-secondary-text: {{ $theme['secondary_text'] }};
            --pp-ink: #1e293b;
            --pp-muted: #64748b;
        }

        html, body {
            background-color: var(--pp-bg) !important;
            color: var(--pp-ink) !important;
            font-family: 'Inter', 'Noto Sans Thai', ui-sans-serif, system-ui, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        [x-cloak] { display: none !important; }

        .pp-shell {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background-color: var(--pp-bg);
        }

        .pp-header {
            position: sticky;
            top: 0;
            z-index: 30;
            background-color: var(--pp-surface);
            border-bottom: 1px solid var(--pp-border);
        }

        .pp-card {
            background-color: var(--pp-surface);
            border: 1px solid var(--pp-border);
            border-radius: 1.35rem;
            box-shadow: 0 8px 24px -14px rgba(15, 23, 42, 0.12);
        }

        .pp-card-soft {
            background-color: var(--pp-surface-soft);
            border: 1px solid var(--pp-border);
            border-radius: 1.15rem;
        }

        .pp-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            background-color: var(--pp-accent);
            color: #ffffff;
            font-weight: 700;
            border-radius: 0.9rem;
            padding: 0.6rem 1.05rem;
            font-size: 0.875rem;
            line-height: 1.25;
            transition: background-color 150ms ease, transform 120ms ease;
            cursor: pointer;
            border: none;
        }

        .pp-btn-primary:hover { background-color: var(--pp-accent-hover); }
        .pp-btn-primary:active { transform: scale(0.98); }
        .pp-btn-primary:disabled { opacity: 0.6; cursor: not-allowed; }

        .pp-btn-soft {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            background-color: var(--pp-accent-soft);
            color: var(--pp-accent-text);
            font-weight: 600;
            border-radius: 0.85rem;
            padding: 0.5rem 0.9rem;
            font-size: 0.8125rem;
            border: 1px solid var(--pp-border);
            transition: filter 150ms ease, transform 120ms ease;
            cursor: pointer;
        }

        .pp-btn-soft:hover { filter: brightness(0.97); }
        .pp-btn-soft:disabled { opacity: 0.6; cursor: not-allowed; }

        .pp-btn-ghost {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            background-color: #ffffff;
            color: #334155;
            font-weight: 600;
            border-radius: 0.85rem;
            padding: 0.5rem 0.85rem;
            font-size: 0.8125rem;
            border: 1px solid var(--pp-border);
            cursor: pointer;
        }

        .pp-btn-ghost:hover { background-color: var(--pp-surface-soft); }

        .pp-input {
            width: 100%;
            background-color: #ffffff;
            color: #1e293b;
            border: 1px solid var(--pp-border);
            border-radius: 0.85rem;
            padding: 0.55rem 0.85rem;
            font-size: 0.875rem;
            outline: none;
            transition: border-color 150ms ease, box-shadow 150ms ease;
        }

        .pp-input:focus {
            border-color: var(--pp-accent);
            box-shadow: 0 0 0 3px var(--pp-accent-soft);
        }

        .pp-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            border-radius: 9999px;
            padding: 0.25rem 0.65rem;
            font-size: 0.75rem;
            font-weight: 600;
            background-color: var(--pp-accent-soft);
            color: var(--pp-accent-text);
        }

        .pp-chip-input:checked + .pp-chip-pill {
            outline: 2px solid var(--pp-accent);
            outline-offset: 1px;
            background-color: var(--pp-accent-soft) !important;
            color: var(--pp-accent-text) !important;
            font-weight: 800;
        }

        .pp-tab-desktop {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 0.95rem;
            border-radius: 0.9rem;
            font-size: 0.85rem;
            font-weight: 600;
            color: #475569;
            transition: all 150ms ease;
            text-decoration: none;
            cursor: pointer;
        }

        .pp-tab-desktop:hover {
            background-color: var(--pp-surface-soft);
            color: var(--pp-ink);
        }

        .pp-tab-desktop.is-active {
            background-color: var(--pp-accent-soft);
            color: var(--pp-accent-text);
        }

        .pp-bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            z-index: 40;
            background-color: var(--pp-surface);
            border-top: 1px solid var(--pp-border);
            padding-bottom: env(safe-area-inset-bottom);
            box-shadow: 0 -6px 20px -12px rgba(15, 23, 42, 0.14);
        }

        .pp-bottom-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.15rem;
            padding: 0.5rem 0.25rem;
            font-size: 0.6875rem;
            font-weight: 600;
            color: #64748b;
            text-decoration: none;
            cursor: pointer;
            border: none;
            background: transparent;
            width: 100%;
        }

        .pp-bottom-item.is-active {
            color: var(--pp-accent-text);
        }

        .pp-bottom-item.is-active .pp-bottom-dot {
            background-color: var(--pp-accent-soft);
            color: var(--pp-accent-text);
        }

        .pp-bottom-dot {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.2rem 0.65rem;
            border-radius: 9999px;
            font-size: 1rem;
            line-height: 1.1;
        }

        .pp-progress-track {
            height: 0.55rem;
            width: 100%;
            border-radius: 9999px;
            background-color: var(--pp-surface-soft);
            border: 1px solid var(--pp-border);
            overflow: hidden;
        }

        .pp-progress-fill {
            height: 100%;
            border-radius: 9999px;
            background-color: var(--pp-accent);
            transition: width 300ms ease;
        }

        .pp-calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 0.35rem;
        }

        .pp-cal-cell {
            min-height: 4.5rem;
            border-radius: 0.9rem;
            border: 1px solid var(--pp-border);
            background-color: #ffffff;
            padding: 0.35rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: border-color 150ms ease, background-color 150ms ease;
            text-decoration: none;
            color: #1e293b;
        }

        .pp-cal-cell:hover { background-color: var(--pp-surface-soft); }
        .pp-cal-cell.is-outside { opacity: 0.45; background-color: #f8fafc; }
        .pp-cal-cell.is-selected { border: 2px solid var(--pp-accent); background-color: var(--pp-surface-soft); }
        .pp-cal-cell.is-period { background-color: #fff1f5; border-color: #f9a8d4; }

        .pp-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 50;
            background-color: rgba(15, 23, 42, 0.45);
            display: flex;
            align-items: flex-end;
            justify-content: center;
            padding: 0;
        }

        @media (min-width: 640px) {
            .pp-modal-backdrop {
                align-items: center;
                padding: 1rem;
            }
            .pp-cal-cell { min-height: 5.5rem; padding: 0.5rem; }
        }

        .pp-modal-sheet {
            width: 100%;
            max-width: 34rem;
            max-height: 90vh;
            overflow-y: auto;
            background-color: #ffffff;
            border: 1px solid var(--pp-border);
            border-top-left-radius: 1.5rem;
            border-top-right-radius: 1.5rem;
            padding: 1.25rem;
            box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.22);
        }

        @media (min-width: 640px) {
            .pp-modal-sheet {
                border-radius: 1.5rem;
                padding: 1.5rem;
            }
        }

        .tabular-nums { font-variant-numeric: tabular-nums; }

        /* ── Utility fallbacks for classes beyond compiled app.css bundle ── */
        .p-3\.5 { padding: 0.875rem; }
        .gap-3\.5 { gap: 0.875rem; }
        .space-y-3\.5 > :not(:last-child) { margin-bottom: 0.875rem; }
        .h-20 { height: 5rem; }
        .opacity-65 { opacity: 0.65; }
        .shadow-xs { box-shadow: 0 1px 2px 0 rgba(15, 23, 42, 0.05); }
        .active\:scale-95:active { transform: scale(0.95); }
        .tracking-\[0\.45em\] { letter-spacing: 0.45em; }
        .max-w-\[240px\] { max-width: 240px; }

        @media (min-width: 640px) {
            .sm\:inline-flex { display: inline-flex; }
            .sm\:text-sm { font-size: 0.875rem; line-height: 1.25rem; }
            .sm\:text-lg { font-size: 1.125rem; line-height: 1.75rem; }
            .sm\:text-2xl { font-size: 1.5rem; line-height: 2rem; }
        }

        @media (min-width: 1024px) {
            .lg\:grid-cols-7 { grid-template-columns: repeat(7, minmax(0, 1fr)); }
            .lg\:grid-cols-12 { grid-template-columns: repeat(12, minmax(0, 1fr)); }
            .lg\:col-span-4 { grid-column: span 4 / span 4; }
            .lg\:col-span-5 { grid-column: span 5 / span 5; }
            .lg\:col-span-7 { grid-column: span 7 / span 7; }
            .lg\:col-span-8 { grid-column: span 8 / span 8; }
        }
    </style>
</head>
<body class="pp-shell">
    {{ $slot }}

    @include('partials.sweetalert')
    @livewireScripts

    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('{{ route('partner-planner.sw') }}', { scope: '/daily-planner' })
                    .catch(() => {});
            });
        }
    </script>
</body>
</html>
