{{-- Pantalla de prueba: página suelta (sin Inertia) para que el SDK de Facebook tenga sus propias cabeceras de seguridad. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Probar coexistencia WhatsApp</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; max-width: 720px; margin: 0 auto; padding: 24px 16px 48px; color: #1c2430; background: #f6f7f9; }
        h1 { font-size: 22px; margin: 12px 0 4px; }
        h2 { font-size: 16px; margin: 0 0 8px; }
        section { background: #fff; border: 1px solid #dfe3e8; border-radius: 10px; padding: 16px; margin-top: 16px; }
        label { display: block; font-weight: 600; margin-bottom: 12px; }
        input, select { display: block; width: 100%; box-sizing: border-box; margin-top: 4px; padding: 9px; font: inherit; border: 1px solid #b9c0c9; border-radius: 6px; background: #fff; color: inherit; }
        button { padding: 11px 18px; font: inherit; font-weight: 600; color: #fff; background: #0b7a4b; border: 0; border-radius: 6px; cursor: pointer; }
        button:disabled { background: #6b7480; cursor: not-allowed; }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: 4px 16px; margin: 0; }
        dd { margin: 0; font-family: monospace; overflow-wrap: anywhere; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; font-size: 13px; margin: 0; }
        li { margin-bottom: 6px; }
        code { overflow-wrap: anywhere; }
        .error { color: #b3261e; font-weight: 600; }
    </style>
</head>
<body>
    <a href="{{ route('settings.whatsapp.edit') }}">← Conexión WhatsApp</a>
    <h1>Probar coexistencia WhatsApp</h1>
    <p>Abre el registro de Meta para vincular un número que ya usa la app WhatsApp Business. Esta pantalla no guarda nada en el sistema.</p>

    <section>
        <label>ID de configuración (config_id)
            <input id="config-id" inputmode="numeric" autocomplete="off" placeholder="Ej. 1234567890123456" value="{{ config('services.whatsapp.signup_config_id') }}">
        </label>
        <label>Versión del registro
            <select id="version">
                <option value="v4">v4 (coexistencia pedida con featureType)</option>
                <option value="v5">v5 (coexistencia activa por defecto)</option>
            </select>
        </label>
        <button id="launch" type="button" disabled>Abrir registro y ver el QR</button>
        <p id="status" role="status">Cargando el SDK de Facebook…</p>
        <p><strong>Ojo:</strong> ver el QR no cambia nada, pero escanearlo y terminar el proceso vincula el número de verdad.</p>
    </section>

    <section>
        <h2>Resultado</h2>
        <dl>
            <dt>code</dt><dd id="r-code">—</dd>
            <dt>waba_id</dt><dd id="r-waba_id">—</dd>
            <dt>phone_number_id</dt><dd id="r-phone_number_id">—</dd>
            <dt>business_id</dt><dd id="r-business_id">—</dd>
            <dt>evento</dt><dd id="r-event">—</dd>
        </dl>
        <p>El code vence a los 30 segundos. En coexistencia Meta puede devolver solo el waba_id, sin phone_number_id.</p>
        <h2>Registro</h2>
        <pre id="log"></pre>
    </section>

    <section>
        <h2>Qué debe estar configurado en Meta</h2>
        <ol>
            <li><strong>Configuración:</strong> en la app {{ config('services.whatsapp.signup_app_id') }}, entra a «Inicio de sesión con Facebook para empresas» → «Configuraciones», crea una con la variante «Registro insertado de WhatsApp» y copia su ID arriba.</li>
            <li><strong>Dominio:</strong> en la configuración de ese mismo producto, agrega <code>{{ request()->getSchemeAndHttpHost() }}</code> a los dominios permitidos y a las URI de redirección de OAuth válidas, y activa «Iniciar sesión con el SDK para JavaScript».</li>
            <li><strong>HTTPS:</strong> esta página debe abrirse con <code>https://</code>.</li>
            <li><strong>Celular:</strong> el número debe estar en WhatsApp Business 2.24.17 o superior.</li>
        </ol>
    </section>

    <script>
        const el = (id) => document.getElementById(id);
        const status = (text, isError = false) => {
            el('status').textContent = text;
            el('status').className = isError ? 'error' : '';
        };
        const log = (title, data) => {
            el('log').textContent += `[${new Date().toLocaleTimeString()}] ${title}\n${data === undefined ? '' : JSON.stringify(data, null, 2) + '\n'}\n`;
        };
        const show = (key, value) => { if (value) el('r-' + key).textContent = value; };

        el('config-id').value ||= localStorage.getItem('wa-signup-config-id') || '';

        window.fbAsyncInit = function () {
            FB.init({
                appId: @json((string) config('services.whatsapp.signup_app_id')),
                autoLogAppEvents: true,
                xfbml: true,
                version: @json(config('services.whatsapp.signup_sdk_version')),
            });
            if (location.protocol !== 'https:') {
                status('El SDK cargó, pero Facebook solo permite el registro si abres esta página con https://', true);
                return;
            }
            el('launch').disabled = false;
            status('SDK listo.');
        };

        // Meta manda aquí los datos del número (o en qué paso se canceló).
        window.addEventListener('message', (event) => {
            let host;
            try { host = new URL(event.origin).hostname; } catch { return; }
            if (host !== 'facebook.com' && !host.endsWith('.facebook.com')) return;

            let message;
            try { message = typeof event.data === 'string' ? JSON.parse(event.data) : event.data; } catch { return; }
            if (message?.type !== 'WA_EMBEDDED_SIGNUP') return;

            log('Mensaje de Meta', message);
            show('event', message.event);
            ['waba_id', 'phone_number_id', 'business_id'].forEach((key) => show(key, message.data?.[key]));
        });

        el('launch').addEventListener('click', () => {
            const configId = el('config-id').value.trim();
            if (!/^\d+$/.test(configId)) {
                status('Pega el config_id de Meta (solo números).', true);
                el('config-id').focus();
                return;
            }
            localStorage.setItem('wa-signup-config-id', configId);
            ['code', 'waba_id', 'phone_number_id', 'business_id', 'event'].forEach((key) => { el('r-' + key).textContent = '—'; });

            const extras = el('version').value === 'v5'
                ? { version: 'v5' }
                : { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3' };

            status('Ventana de Meta abierta. Elige conectar tu app WhatsApp Business y escribe el número para llegar al QR.');
            log('Abriendo registro', { config_id: configId, extras });

            FB.login((response) => {
                log('Respuesta de FB.login', response);
                const code = response.authResponse?.code;
                show('code', code);
                status(code ? 'Registro terminado: Meta devolvió el code.' : 'La ventana se cerró sin terminar el registro.', !code);
            }, {
                config_id: configId,
                response_type: 'code',
                override_default_response_type: true,
                extras,
            });
        });
    </script>
    <script async defer crossorigin="anonymous" src="https://connect.facebook.net/en_US/sdk.js"
        onerror="status('No se pudo cargar el SDK de Facebook. Revisa la red o desactiva el bloqueador de anuncios.', true)"></script>
</body>
</html>
