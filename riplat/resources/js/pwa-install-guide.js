/*
 * Instrucciones de instalación de la PWA según dispositivo y navegador.
 *
 * Solo Chrome/Edge (Android y escritorio) disparan "beforeinstallprompt" y
 * permiten instalar con un botón. En iPhone/iPad hay que hacerlo a mano
 * desde el menú Compartir, así que se muestran los pasos.
 *
 * En los pasos, el texto "{share}" se reemplaza por el ícono de Compartir.
 */

export function detectInstallPlatform({ userAgent = '', platform = '', maxTouchPoints = 0 } = {}) {
	const ua = userAgent;
	// iPadOS se presenta como Mac; se distingue por la pantalla táctil.
	const isIOS = /iPhone|iPad|iPod/.test(ua) || (platform === 'MacIntel' && maxTouchPoints > 1);

	if (isIOS) {
		// Navegadores internos (Instagram, Facebook, WhatsApp, TikTok, app de Google…)
		// no ofrecen "Agregar a pantalla de inicio".
		if (/FBAN|FBAV|Instagram|WhatsApp|Line\/|Twitter|TikTok|musical_ly|BytedanceWebview|GSA\/|LinkedInApp|Snapchat/i.test(ua)) {
			return 'ios-inapp';
		}

		if (/CriOS|FxiOS|EdgiOS|OPiOS|OPT\//.test(ua)) {
			return 'ios-other';
		}

		return 'ios-safari';
	}

	if (/Android/.test(ua)) {
		if (/SamsungBrowser/.test(ua)) {
			return 'android-samsung';
		}

		if (/Firefox/.test(ua)) {
			return 'android-firefox';
		}

		return 'android';
	}

	if (/Firefox/.test(ua)) {
		return 'desktop-firefox';
	}

	if (/Macintosh/.test(ua) && /Safari/.test(ua) && !/Chrome|Chromium|Edg\//.test(ua)) {
		return 'mac-safari';
	}

	return 'desktop';
}

export const INSTALL_GUIDES = {
	'ios-safari': {
		title: 'Instalar en iPhone o iPad',
		steps: [
			'Tocá el botón Compartir {share} en la barra de Safari. Si no lo ves, tocá primero ··· (Más).',
			'Deslizá hacia abajo y elegí “Agregar a pantalla de inicio”.',
			'Si aparece “Abrir como app web”, dejalo activado.',
			'Tocá “Agregar”. Riplat va a quedar en tu pantalla de inicio como una app.',
		],
	},
	'ios-other': {
		title: 'Instalar en iPhone o iPad',
		steps: [
			'Tocá el botón Compartir {share} en la barra de direcciones.',
			'Elegí “Agregar a pantalla de inicio” y confirmá con “Agregar”.',
		],
		note: 'Si la opción no aparece, abrí Riplat en Safari y seguí los mismos pasos.',
	},
	'ios-inapp': {
		title: 'Abrí Riplat en Safari',
		steps: [
			'Estás dentro del navegador de otra app, que no permite instalar.',
			'Tocá el menú ··· de esta pantalla y elegí “Abrir en Safari” (o “Abrir en el navegador”).',
			'En Safari, tocá Compartir {share} y luego “Agregar a pantalla de inicio”.',
		],
	},
	android: {
		title: 'Instalar en Android',
		steps: [
			'Abrí el menú ⋮ de Chrome, arriba a la derecha.',
			'Elegí “Instalar app” o “Agregar a la pantalla principal”.',
			'Confirmá con “Instalar”.',
		],
	},
	'android-samsung': {
		title: 'Instalar en Samsung Internet',
		steps: [
			'Tocá el menú ≡ en la barra de abajo.',
			'Elegí “Agregar página a” y después “Pantalla de inicio”.',
		],
	},
	'android-firefox': {
		title: 'Instalar con Firefox',
		steps: [
			'Abrí el menú ⋮ de Firefox.',
			'Elegí “Instalar” o “Agregar a pantalla de inicio”.',
		],
	},
	'mac-safari': {
		title: 'Instalar en Mac',
		steps: [
			'En la barra de menú, abrí “Archivo”.',
			'Elegí “Agregar al Dock” y confirmá con “Agregar”.',
		],
		note: 'Requiere Safari 17 o posterior (macOS Sonoma).',
	},
	'desktop-firefox': {
		title: 'Instalar en la computadora',
		steps: [
			'Firefox para computadora no permite instalar apps web.',
			'Abrí Riplat en Chrome o Edge y usá la opción “Instalar Riplat”.',
		],
	},
	desktop: {
		title: 'Instalar en la computadora',
		steps: [
			'Hacé clic en el ícono de instalar, a la derecha de la barra de direcciones.',
			'Si no aparece, abrí el menú ⋮ y elegí “Instalar Riplat” (o “Transmitir, guardar y compartir” → “Instalar página como app”).',
		],
	},
};

export function getInstallGuide(platformKey) {
	return INSTALL_GUIDES[platformKey] || INSTALL_GUIDES.desktop;
}
