@php
    $cuentaId = auth()->user()->cuenta?->id;
    abort_unless($cuentaId, 403);
@endphp

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#11cec7">
    <meta name="application-name" content="Riplat">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa-icon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('pwa-icon-180.png') }}">

    <title>@yield('title', 'Riplat')</title>

    <script type="application/json" id="riplat-offline-context">@json($offlineContext)</script>
    <script src="{{ asset('offline-queue.js') }}" defer></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    
</head>

<body>

<div class="app-shell">

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-symbol">
                <img
                    src="{{ asset('images/riplat-logo-light.jpg') }}"
                    alt=""
                >
            </div>

            <span>Riplat</span>
        </div>

        <nav class="sidebar-nav">

            <a
                href="{{ route('dashboard.account', $cuentaId) }}"
                class="nav-item {{ request()->routeIs('dashboard.account') ? 'active' : '' }}"
            >
                <i class="nav-icon" data-lucide="house" aria-hidden="true"></i>
                <span>Inicio</span>
            </a>

            <a
                href="{{ route('movimientos.index', $cuentaId) }}"
                class="nav-item {{ request()->routeIs('movimientos.index') ? 'active' : '' }}"
            >
                <i class="nav-icon" data-lucide="arrow-left-right" aria-hidden="true"></i>
                <span>Movimientos</span>
            </a>

            <a
                href="{{ route('assistant.index', $cuentaId) }}"
                class="nav-item {{ request()->routeIs('assistant.index') ? 'active' : '' }}"
            >
                <i class="nav-icon" data-lucide="sparkles" aria-hidden="true"></i>
                <span>Chat IA</span>
            </a>

            <a
                href="{{ route('profile', $cuentaId) }}"
                class="nav-item {{ request()->routeIs('profile') ? 'active' : '' }}"
            >
                <i class="nav-icon" data-lucide="circle-user-round" aria-hidden="true"></i>
                <span>Perfil</span>
            </a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="nav-item" type="submit">
                    <i class="nav-icon" data-lucide="log-out" aria-hidden="true"></i>
                    <span>Cerrar sesión</span>
                </button>
            </form>

        </nav>

        <div class="sidebar-slogan">
            Entendé tu dinero.<br>
            Decidí tu futuro.
        </div>

    </aside>

    {{-- data-local-page: qué pantalla redibujar con los datos locales sin conexión --}}
    <main class="main-content" data-local-page="@yield('local-page')">
        @yield('content')
    </main>

</div>

<nav class="mobile-nav">

    <a
        href="{{ route('dashboard.account', $cuentaId) }}"
        class="mobile-nav-item {{ request()->routeIs('dashboard.account') ? 'active' : '' }}"
    >
        <i class="nav-icon" data-lucide="house" aria-hidden="true"></i>
        <small>Inicio</small>
    </a>

    <a
        href="{{ route('movimientos.index', $cuentaId) }}"
        class="mobile-nav-item {{ request()->routeIs('movimientos.index') ? 'active' : '' }}"
    >
        <i class="nav-icon" data-lucide="arrow-left-right" aria-hidden="true"></i>
        <small>Movimientos</small>
    </a>

    <a
        href="{{ route('assistant.index', $cuentaId) }}"
        class="mobile-nav-item {{ request()->routeIs('assistant.index') ? 'active' : '' }}"
    >
        <i class="nav-icon" data-lucide="sparkles" aria-hidden="true"></i>
        <small>Chat IA</small>
    </a>

    <a
        href="{{ route('profile', $cuentaId) }}"
        class="mobile-nav-item {{ request()->routeIs('profile') ? 'active' : '' }}"
    >
        <i class="nav-icon" data-lucide="circle-user-round" aria-hidden="true"></i>
        <small>Perfil</small>
    </a>

</nav>
<div class="connection-status" id="connection-status" role="status" aria-live="polite" hidden>
    <span class="connection-status-dot" aria-hidden="true"></span>
    <span class="connection-status-text" id="connection-status-text"></span>
    <button type="button" class="connection-status-action" id="connection-status-action" hidden></button>
</div>
@include('components.pwa-install')
@stack('scripts')
</body>
</html>