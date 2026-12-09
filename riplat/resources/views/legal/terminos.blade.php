@extends('layouts.guest')

@section('title', 'Términos y Condiciones | Riplat')
@section('shell-class', 'auth-shell-wide')

@section('content')
<article class="auth-form-panel legal-panel" aria-labelledby="legal-title">
    <p class="eyebrow">Marco legal</p>
    <h1 id="legal-title">Términos y Condiciones de Uso de Riplat</h1>
    <p class="legal-meta">Última actualización: 09/12/2026</p>

    <div class="legal-body">
        <p>
            Bienvenido a Riplat ("la Aplicación", "la Plataforma" o "el Servicio"). Al registrarte, acceder o utilizar
            nuestra Aplicación Web Progresiva (PWA), aceptás quedar vinculado legalmente por los presentes Términos y
            Condiciones de Uso. Si no estás de acuerdo con alguno de los términos aquí establecidos, te solicitamos que
            no utilices la plataforma.
        </p>

        <h2>1. Naturaleza del Servicio y Exención de Responsabilidad Financiera</h2>
        <p>Riplat es una herramienta tecnológica diseñada exclusivamente para el registro, organización y visualización de finanzas personales.</p>
        <ul>
            <li><strong>No somos una entidad financiera:</strong> Riplat no capta fondos públicos, no procesa pagos, no realiza transferencias de dinero ni se encuentra regulada por el Banco Central de la República Argentina (BCRA) ni por la Comisión Nacional de Valores (CNV).</li>
            <li><strong>Ausencia de asesoramiento profesional:</strong> Las respuestas, balances y evaluaciones de viabilidad de gastos generadas por la plataforma o su asistente de Inteligencia Artificial tienen un carácter estrictamente informativo y matemático. Bajo ninguna circunstancia constituyen asesoramiento financiero, contable, legal o de inversión profesional certificado. El usuario asume la total responsabilidad por las decisiones económicas que tome basándose en la información reflejada en la plataforma.</li>
        </ul>

        <h2>2. Registro, Cuenta y Minimización de Datos</h2>
        <ul>
            <li>Para utilizar Riplat, el usuario debe crear una cuenta proporcionando únicamente un correo electrónico válido, una contraseña y un apodo o nombre de pila (nickname).</li>
            <li>El usuario garantiza que es mayor de 18 años y que cuenta con capacidad legal para contratar.</li>
            <li>La contraseña es personal e intransferible. El usuario es el único responsable de mantener la confidencialidad de sus credenciales de acceso.</li>
            <li>Riplat aplica el principio de <strong>Minimización de Datos</strong>. No solicitamos, no almacenamos y prohibimos expresamente el ingreso de Información de Identificación Personal (PII) sensible, como números de DNI, números de cuentas bancarias (CBU/CVU), tarjetas de crédito o credenciales de acceso a entidades de terceros.</li>
        </ul>

        <h2>3. Asistente Conversacional e Inteligencia Artificial</h2>
        <p>Riplat integra un asistente financiero conversacional potenciado por la API de modelos de lenguaje de terceros (Google Gemini). Al utilizar la función de chat:</p>
        <ul>
            <li>El usuario comprende que las solicitudes (prompts) enviadas para el registro de ingresos o gastos son procesadas mediante tecnología de Inteligencia Artificial.</li>
            <li>Riplat anonimiza las consultas, enviando al proveedor de IA únicamente el contexto semántico estrictamente necesario para clasificar la operación, sin incluir el correo electrónico ni la identidad del usuario.</li>
            <li>Si bien el sistema orquesta y valida matemáticamente los resultados antes de guardarlos, la naturaleza de los modelos de lenguaje puede generar respuestas imprecisas. El usuario debe revisar periódicamente sus saldos y balances en el Dashboard para confirmar la exactitud de los registros.</li>
        </ul>

        <h2>4. Disponibilidad del Servicio y Modo Offline</h2>
        <p>Riplat está construida bajo una arquitectura Offline-First. Si el usuario pierde la conexión a Internet, podrá seguir ingresando registros que quedarán encolados localmente en su dispositivo.</p>
        <ul>
            <li><strong>Sincronización:</strong> Los datos pendientes se enviarán al servidor automáticamente al recuperar la conectividad. El usuario es responsable de no borrar los datos de su navegador (LocalStorage / Caché) antes de que la sincronización se haya completado, ya que esto resultaría en la pérdida irrecuperable de dichos registros.</li>
            <li><strong>Disponibilidad:</strong> El equipo de Riplat realiza sus mayores esfuerzos para garantizar la disponibilidad continua del servicio. Sin embargo, no garantizamos que la plataforma esté libre de interrupciones, demoras o ventanas de mantenimiento programado.</li>
        </ul>

        <h2>5. Propiedad Intelectual</h2>
        <p>
            Todos los derechos de propiedad intelectual, derechos de autor, marcas comerciales y código fuente
            (incluyendo el diseño de interfaz, algoritmos de orquestación, logotipos, la marca "Riplat" y su lema) son
            propiedad exclusiva de sus autoras y titulares.
        </p>
        <p>
            El usuario recibe una licencia de uso personal, limitada, no exclusiva, revocable e intransferible para
            utilizar la Aplicación según los fines previstos en estos Términos. Queda prohibido descompilar, aplicar
            ingeniería inversa, copiar, reproducir o comercializar cualquier componente del software de Riplat.
        </p>

        <h2>6. Modalidad Freemium, Suscripción y Cancelación (SaaS)</h2>
        <p>Riplat opera bajo un modelo Freemium de Software como Servicio (SaaS):</p>
        <ul>
            <li><strong>Plan Gratuito:</strong> El registro manual de ingresos y gastos, la configuración de reglas financieras y la visualización del Dashboard financiero son gratuitos.</li>
            <li><strong>Plan Pago (Asistente IA):</strong> El uso del asistente conversacional con Inteligencia Artificial —que ofrece la ventaja de automatizar la carga de movimientos y consultar la viabilidad de gastos mediante lenguaje humano— corresponde a una modalidad de suscripción periódica. Durante la etapa actual de lanzamiento (MVP académico), el acceso al asistente puede encontrarse habilitado de forma promocional sin costo.</li>
            <li><strong>Pagos:</strong> En los planes pagos habilitados, los cargos se facturarán por adelantado según el plan elegido a través de pasarelas de pago de terceros habilitadas.</li>
            <li><strong>Derecho de Revocación y Baja:</strong> Conforme a la Ley de Defensa del Consumidor (Ley N° 24.240), cuando se contrate una suscripción paga el usuario dispondrá del "Botón de Arrepentimiento" para cancelar su contratación inicial dentro de los diez (10) días corridos sin costo alguno, y podrá solicitar la baja de su suscripción en cualquier momento desde la configuración de su cuenta para detener la facturación del siguiente ciclo.</li>
        </ul>

        <h2>7. Limitación de Responsabilidad</h2>
        <p>
            En la máxima medida permitida por la legislación vigente, Riplat, sus titulares y desarrolladoras no serán
            responsables por ningún daño indirecto, lucro cesante, pérdida de chance, pérdida de ahorros o pérdida de
            datos derivados del uso o la imposibilidad de uso de la plataforma. En el caso de usuarios con suscripción
            paga, la responsabilidad total acumulada de Riplat estará limitada al monto abonado por el usuario durante
            los últimos doce (12) meses.
        </p>

        <h2>8. Modificaciones a los Términos</h2>
        <p>
            Riplat se reserva el derecho de modificar estos Términos y Condiciones en cualquier momento. Las
            modificaciones significativas serán notificadas a través de la interfaz de la Aplicación o mediante correo
            electrónico con una antelación mínima de quince (15) días a su entrada en vigencia. El uso continuado del
            servicio implicará la aceptación de los nuevos términos.
        </p>

        <h2>9. Jurisdicción y Ley Aplicable</h2>
        <p>
            Estos Términos y Condiciones se rigen por las leyes de la República Argentina. Cualquier controversia
            derivada de la interpretación o ejecución de los mismos se someterá a la jurisdicción de los Tribunales
            Ordinarios competentes, renunciando expresamente a cualquier otro fuero o jurisdicción.
        </p>

        <h2>10. Contacto y Soporte</h2>
        <p>
            Ante cualquier duda sobre estos Términos y Condiciones o sobre el funcionamiento de la plataforma, podés
            comunicarte con nuestro equipo de soporte a través del correo electrónico:
            <a href="mailto:{{ config('app.contact_email') }}">{{ config('app.contact_email') }}</a>.
        </p>
    </div>

    <div class="legal-footer-links">
        <a href="{{ route('legal.privacy') }}">Ver Política de Privacidad</a>
        @auth
            <a href="{{ route('home') }}">Volver a mi cuenta</a>
        @else
            <a href="{{ route('register') }}">Volver al registro</a>
        @endauth
    </div>
</article>
@endsection
