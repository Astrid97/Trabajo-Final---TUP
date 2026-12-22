<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#11cec7">
    <meta name="application-name" content="Riplat">
    <meta name="description" content="Riplat: gestión financiera personal con asistente IA, evaluación preventiva de gastos y modo offline.">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa-icon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('pwa-icon-180.png') }}">
    <title>Riplat | Tus finanzas personales con Asistente IA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="landing-page">
    <header class="landing-nav-wrap">
        <nav class="landing-container landing-nav" aria-label="Navegación principal">
            <a class="landing-brand" href="{{ route('home') }}" aria-label="Riplat, inicio">
                <span class="auth-brand-mark">
                    <img src="{{ asset('images/riplat-logo-light.jpg') }}" alt="">
                </span>
                <span>Riplat</span>
            </a>

            <div class="landing-nav-actions">
                <a class="landing-nav-link" href="{{ route('login') }}">Ingresar</a>
                <a class="primary-button landing-nav-cta" href="{{ route('register') }}">Crear cuenta</a>
            </div>
        </nav>
    </header>

    <main>
        <section class="landing-container landing-hero" aria-labelledby="landing-hero-title">
            <div class="landing-hero-copy">
                <span class="landing-pill">Finanzas personales · PWA + IA</span>
                <h1 id="landing-hero-title">
                    Controlá tu plata en segundos, <span>contándoselo a un chat.</span>
                </h1>
                <p class="landing-lead">
                    Anotá ingresos y gastos en lenguaje natural, consultá si te alcanza antes de comprar y llevá
                    tus números al día desde el celular, incluso sin conexión.
                </p>

                <div class="landing-hero-ctas">
                    <a class="primary-button landing-btn-lg" href="{{ route('register') }}">
                        Crear cuenta gratis
                    </a>
                    <a class="secondary-button landing-btn-lg" href="{{ route('login') }}">
                        Ya tengo cuenta
                    </a>
                </div>

                <ul class="landing-trust-list">
                    <li>Sin datos bancarios ni CBU</li>
                    <li>Instalable en tu celular</li>
                    <li>Funciona sin internet</li>
                </ul>
            </div>

            <div class="landing-phone" aria-label="Vista previa del asistente financiero de Riplat">
                <div class="landing-phone-header">
                    <div class="landing-phone-brand">
                        <span class="landing-phone-dot"></span>
                        <strong>Riplat IA</strong>
                    </div>
                    <span class="landing-phone-badge">En línea</span>
                </div>

                <div class="landing-balance-mini">
                    <span>Balance disponible</span>
                    <strong>$ 485.000</strong>
                    <small>Saldo mínimo configurado: $ 300.000</small>
                </div>

                <div class="landing-chat-demo">
                    <div class="landing-bubble user">
                        ¿Me puedo comprar zapatillas de $95.000?
                    </div>
                    <div class="landing-bubble bot">
                        <strong>Riplat IA</strong>
                        Si hacés ese gasto de $ 95.000, tu saldo quedaría en $ 390.000. Sí: respetás tu saldo mínimo y quedarías $ 90.000 por encima.
                    </div>
                    <div class="landing-bubble user">
                        Gasté 18.500 en el súper
                    </div>
                    <div class="landing-bubble bot">
                        <strong>Riplat IA</strong>
                        ¡Listo! Registré un GASTO de $ 18.500 en la categoría Supermercado.
                    </div>
                </div>
            </div>
        </section>

        <section class="landing-container landing-section" aria-labelledby="features-title">
            <div class="landing-section-head">
                <p class="eyebrow">Diseñada para el día a día</p>
                <h2 id="features-title">Todo lo que necesitás, sin planillas eternas</h2>
            </div>

            <div class="landing-grid">
                <article class="landing-card">
                    <div class="landing-card-icon" aria-hidden="true">
                        <i data-lucide="sparkles"></i>
                    </div>
                    <h3>Chat IA en lenguaje humano</h3>
                    <p>
                        Escribí como hablás: <em>“Pagué 25000 de internet”</em> o <em>“Cobré 400000 de sueldo”</em>.
                        Riplat clasifica y valida cada movimiento en tu cuenta.
                    </p>
                </article>

                <article class="landing-card">
                    <div class="landing-card-icon" aria-hidden="true">
                        <i data-lucide="arrow-left-right"></i>
                    </div>
                    <h3>Evaluación antes de gastar</h3>
                    <p>
                        Configurá tu saldo mínimo y tus metas. Antes de una compra, preguntale al asistente cómo
                        impacta en tu presupuesto real.
                    </p>
                </article>

                <article class="landing-card">
                    <div class="landing-card-icon" aria-hidden="true">
                        <i data-lucide="house"></i>
                    </div>
                    <h3>Dashboard visual y claro</h3>
                    <p>
                        Mirá tu balance, ingresos vs. gastos, distribución por categoría y filtrá tus movimientos por
                        fecha desde cualquier pantalla.
                    </p>
                </article>

                <article class="landing-card">
                    <div class="landing-card-icon" aria-hidden="true">
                        <i data-lucide="circle-user-round"></i>
                    </div>
                    <h3>Modo Offline y PWA</h3>
                    <p>
                        Instalala en tu celular como una app. Si te quedás sin señal, tus movimientos se guardan en
                        tu dispositivo y se sincronizan solos al volver la conexión.
                    </p>
                </article>
            </div>
        </section>

        <section class="landing-container landing-section" aria-labelledby="privacy-title">
            <div class="landing-privacy-banner">
                <div>
                    <p class="eyebrow">Privacidad por diseño · Ley 25.326</p>
                    <h2 id="privacy-title">Tus finanzas son tuyas. Solo pedimos lo mínimo.</h2>
                    <p>
                        Para empezar solo necesitás un nickname y un correo electrónico. Nunca te pedimos DNI, CBU,
                        tarjetas ni claves bancarias, y podés eliminar tu cuenta y todos tus registros cuando quieras
                        desde tu Perfil.
                    </p>
                </div>
                <div class="landing-privacy-cta">
                    <a class="primary-button landing-btn-lg" href="{{ route('register') }}">
                        Empezar ahora
                    </a>
                </div>
            </div>
        </section>
    </main>

    <footer class="landing-footer">
        <div class="landing-container landing-footer-inner">
            <div>
                <strong class="landing-footer-brand">Riplat</strong>
                <p class="landing-footer-copy">Gestión financiera personal simple y sin fricción.</p>
            </div>

            <div class="landing-footer-links">
                <a href="{{ route('login') }}">Ingresar</a>
                <a href="{{ route('register') }}">Crear cuenta</a>
                <a href="{{ route('support.index') }}">Soporte</a>
                <a href="{{ route('legal.terms') }}">Términos</a>
                <a href="{{ route('legal.privacy') }}">Privacidad</a>
                <a href="mailto:{{ config('app.contact_email') }}">{{ config('app.contact_email') }}</a>
            </div>
        </div>
    </footer>

    @include('components.pwa-install')
    @stack('scripts')
</body>
</html>
