@extends('layouts.guest')

@section('title', 'Política de Privacidad | Riplat')
@section('shell-class', 'auth-shell-wide')

@section('content')
<article class="auth-form-panel legal-panel" aria-labelledby="legal-title">
    <p class="eyebrow">Protección de datos</p>
    <h1 id="legal-title">Política de Privacidad de Riplat</h1>
    <p class="legal-meta">Última actualización: 09/12/2026</p>

    <div class="legal-body">
        <p>
            En Riplat respetamos tu privacidad y nos comprometemos a proteger los datos personales que compartís con
            nosotros. Esta Política de Privacidad explica cómo recolectamos, utilizamos, almacenamos y protegemos tu
            información cuando utilizás nuestra Aplicación Web Progresiva (PWA) y nuestros servicios, en estricto
            cumplimiento con la <strong>Ley N° 25.326 de Protección de Datos Personales</strong> de la República Argentina.
        </p>

        <h2>1. Responsable del Tratamiento</h2>
        <p>
            El responsable del archivo y tratamiento de la base de datos es el equipo titular de Riplat. Al registrarte
            y utilizar nuestra plataforma, prestás tu consentimiento libre, expreso e informado para que tus datos sean
            tratados conforme a lo estipulado en este documento.
        </p>

        <h2>2. Datos Personales Recolectados (Minimización de Datos)</h2>
        <p>En Riplat aplicamos el principio de minimización de datos (Art. 4, Ley 25.326). Solo recolectamos la información estrictamente necesaria para brindarte el servicio:</p>
        <ul>
            <li><strong>Datos de Registro:</strong> Correo electrónico, un apodo o nombre de pila (nickname) y una contraseña cifrada.</li>
            <li><strong>Datos de Uso y Finanzas:</strong> Registros contables declarativos ingresados por el usuario (montos de ingresos, gastos, categorías, fechas y reglas financieras personales).</li>
            <li><strong>Información Excluida:</strong> Riplat no solicita ni almacena Información de Identificación Personal (PII) sensible, como Documento Nacional de Identidad (DNI), números de cuentas bancarias (CBU/CVU), datos de tarjetas de crédito, ni ningún dato catalogado como "sensible" por la legislación vigente.</li>
        </ul>

        <h2>3. Finalidad del Tratamiento</h2>
        <p>Los datos recolectados se utilizan exclusivamente para las siguientes finalidades:</p>
        <ul>
            <li>Crear y gestionar tu cuenta de usuario.</li>
            <li>Permitir el registro, clasificación y visualización de tus movimientos financieros personales.</li>
            <li>Brindar respuestas a través del asistente conversacional de la plataforma.</li>
            <li>Mejorar la experiencia de usuario y garantizar el correcto funcionamiento técnico de la aplicación.</li>
        </ul>
        <p>Tus datos no serán vendidos, alquilados ni cedidos a terceros para fines publicitarios, de marketing, ni para la elaboración de informes de solvencia crediticia.</p>

        <h2>4. Inteligencia Artificial y Transferencia Internacional de Datos</h2>
        <p>Para el funcionamiento de nuestro asistente financiero conversacional, Riplat utiliza la interfaz de programación de aplicaciones (API) de modelos de lenguaje provista por Google LLC (Gemini).</p>
        <ul>
            <li><strong>Disociación de Datos:</strong> Los comandos de texto (prompts) que enviás a través del chat son procesados y enviados a la API de Gemini mediante técnicas de disociación. Riplat no envía tu correo electrónico ni tu identidad al proveedor de Inteligencia Artificial; solo se transmite el contexto semántico necesario para clasificar la operación financiera.</li>
            <li><strong>Transferencia Internacional:</strong> Al utilizar infraestructura en la nube (Cloud) y servicios de IA globales, es posible que los datos disociados se procesen en servidores ubicados fuera de la República Argentina. Al aceptar esta Política, prestás tu consentimiento expreso para dicha transferencia internacional, la cual se realiza bajo estándares adecuados de protección (Art. 12, Ley 25.326).</li>
        </ul>

        <h2>5. Seguridad y Confidencialidad</h2>
        <p>
            Adoptamos las medidas técnicas y organizativas necesarias para garantizar la seguridad y confidencialidad de
            tus datos personales, de modo de evitar su adulteración, pérdida, consulta o tratamiento no autorizado
            (Art. 9, Ley 25.326). Todos los integrantes del equipo de Riplat que intervienen en el tratamiento de los
            datos están sujetos a una estricta obligación de secreto profesional, la cual subsiste incluso tras la
            finalización de su vínculo con el proyecto.
        </p>

        <h2>6. Derechos de los Titulares (Derechos ARCO)</h2>
        <p>Como titular de los datos, tenés derecho a ejercer el control sobre tu información personal:</p>
        <ul>
            <li><strong>Derecho de Acceso:</strong> Tenés derecho a solicitar y obtener información sobre los datos personales tuyos que obren en nuestra base de datos, en forma gratuita a intervalos no inferiores a seis meses. Riplat responderá a tu solicitud en un plazo máximo de diez (10) días corridos (Art. 14, Ley 25.326).</li>
            <li><strong>Derecho de Rectificación, Actualización y Supresión:</strong> Si tus datos son incorrectos, están desactualizados o deseás eliminar tu cuenta de forma definitiva, podés hacerlo directamente desde la configuración de tu perfil o contactándonos. Riplat procederá a la rectificación o eliminación total de tus registros en un plazo máximo de cinco (5) días hábiles de recibido el reclamo (Art. 16, Ley 25.326).</li>
        </ul>

        <h2>7. Cookies, Almacenamiento Local y Retención de Datos</h2>
        <ul>
            <li><strong>Cookies y LocalStorage:</strong> Riplat utiliza cookies de sesión estrictamente necesarias para mantener tu autenticación y seguridad (protección CSRF), así como almacenamiento local del navegador (LocalStorage / Caché) exclusivamente para el funcionamiento Offline-First de la aplicación. No utilizamos cookies de seguimiento publicitario ni perfiles comerciales de terceros.</li>
            <li><strong>Retención:</strong> Tus datos personales serán conservados únicamente durante el tiempo que tu cuenta permanezca activa para cumplir con las finalidades descritas. Una vez que solicites la supresión de tu cuenta, tus registros financieros y datos de acceso serán destruidos de forma permanente de nuestras bases de datos productivas.</li>
        </ul>

        <h2>8. Órgano de Control (AAIP)</h2>
        <p class="legal-notice">
            La Agencia de Acceso a la Información Pública, en su carácter de Órgano de Control de la Ley N° 25.326,
            tiene la atribución de atender las denuncias y reclamos que interpongan quienes resulten afectados en sus
            derechos por incumplimiento de las normas vigentes en materia de protección de datos personales.
        </p>

        <h2>9. Contacto y Consultas</h2>
        <p>
            Para ejercer tus derechos ARCO o realizar cualquier consulta relacionada con el tratamiento de tus datos
            personales en Riplat, podés comunicarte con nuestro equipo a través del correo electrónico:
            <a href="mailto:{{ config('app.contact_email') }}">{{ config('app.contact_email') }}</a>.
        </p>
    </div>

    <div class="legal-footer-links">
        <a href="{{ route('legal.terms') }}">Ver Términos y Condiciones</a>
        @auth
            <a href="{{ route('home') }}">Volver a mi cuenta</a>
        @else
            <a href="{{ route('register') }}">Volver al registro</a>
        @endauth
    </div>
</article>
@endsection
