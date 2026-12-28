// Service worker de Kudos. Enseña los avisos push y, cuando una navegación falla por falta de conexión, una página
// propia. No guarda nada, así que ni sirve versiones antiguas ni deja en el dispositivo páginas o datos de una sesión.
// Cómo retirarlo: docs/infra/operacion.md §2.

// Va aquí dentro, y no en un archivo, para no necesitar una caché que habría que renovar en cada cambio. No puede pedir
// nada a la red: ni las fuentes ni el CSS de la SPA. Los colores son los de Azulejo (src/styles).
const OFFLINE_PAGE = `<!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="light dark" />
    <title>Sin conexión · Kudos</title>
    <style>
      :root { --canvas: #F5F7FB; --ink: #0F1733; --muted: #4A5372; --accent: #2342C2; --on-accent: #FFFFFF; }
      @media (prefers-color-scheme: dark) {
        :root { --canvas: #0B1022; --ink: #EEF2FB; --muted: #A4ADC8; --accent: #93A9FF; --on-accent: #0B1022; }
      }
      body { margin: 0; min-height: 100vh; display: grid; place-content: center; box-sizing: border-box; padding: 1.5rem; background: var(--canvas); color: var(--ink); font: 1rem/1.5 system-ui, sans-serif; text-align: center; }
      h1 { margin: 0; font: 600 2rem/1.2 Georgia, serif; }
      p { margin: .75rem 0 1.5rem; max-width: 26rem; color: var(--muted); }
      a { justify-self: center; padding: .75rem 1.25rem; border-radius: .375rem; background: var(--accent); color: var(--on-accent); font-weight: 600; text-decoration: none; }
      a:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
    </style>
  </head>
  <body>
    <main>
      <h1>Sin conexión</h1>
      <p>No se ha podido cargar la página. Comprueba tu conexión a internet e inténtalo de nuevo.</p>
      <a href="">Reintentar</a>
    </main>
  </body>
</html>`;

// Una versión nueva sustituye a la anterior sin esperar a que se cierren todas las pestañas.
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('fetch', (event) => {
  // Lo demás (la API, las imágenes, los archivos de la SPA) sigue su camino normal, como si no hubiera service worker.
  if (event.request.mode !== 'navigate') return;

  event.respondWith(fetch(event.request).catch(() => new Response(OFFLINE_PAGE, {
    status: 503,
    headers: { 'Content-Type': 'text/html; charset=utf-8' },
  })));
});

// Lo que envía la API: docs/backend/api.md §13.
self.addEventListener('push', (event) => {
  const { kind, title, message, url } = event.data.json();

  event.waitUntil(self.registration.showNotification(title, {
    body: message,
    icon: '/icons/icon-192.png',
    lang: 'es',
    data: { url },
    // Los mensajes de una conversación llevan la misma `url`: el último sustituye al anterior y vuelve a avisar.
    ...(kind === 'message' && { tag: url, renotify: true }),
  }));
});

// La ruta de un aviso o, si no es de Kudos, la portada. Se comprueba ya interpretada: `/\otra.web` también sale de Kudos.
const getPagePath = (url) => {
  try {
    const { origin, pathname, search, hash } = new URL(url ?? '/', self.location.origin);
    if (origin === self.location.origin && /^\/(?!\/)/.test(pathname)) return `${pathname}${search}${hash}`;
  } catch { /* No es una dirección. */ }
  return '/';
};

const openPage = async (path) => {
  // La primera es la última que se ha usado.
  const [tab] = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  if (!tab) return self.clients.openWindow(path);

  // Cambia de página la propia web (main.jsx): `navigate()` la recargaría y se perderían los borradores de los mensajes.
  tab.postMessage({ path });
  return tab.focus();
};

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(openPage(getPagePath(event.notification.data.url)));
});
