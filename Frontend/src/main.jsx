import React from 'react';
import ReactDOM from 'react-dom/client';
import {createBrowserRouter, RouterProvider} from 'react-router-dom';
import {routes} from './routes/routes.jsx';
import '@fontsource-variable/inter/opsz.css';
import '@fontsource-variable/inter/opsz-italic.css';
import '@fontsource-variable/fraunces/opsz.css';
import './index.css';
import {AppProviders} from "./app/AppProviders.jsx";
import {fetchCsrfCookie} from './core/axiosClient.js';
import {unsubscribeFromPush} from './lib/push.js';
import {captureInstallPrompt} from './store/useInstallStore.js';
import {selectUserId, useSessionStore} from './store/useSessionStore.js';

// Al arrancar, y no solo antes del login: una sesión que ya estaba abierta también necesita la cookie XSRF-TOKEN
// para su primera petición que escribe. No retiene el render: las lecturas no la necesitan.
fetchCsrfCookie();

// El navegador avisa una sola vez de que Kudos se puede instalar, normalmente antes de que se abra «Ajustes».
captureInstallPrompt();

// Solo en la versión compilada: en desarrollo, su página «Sin conexión» taparía que el servidor de Vite está parado.
// Tras `load`, para no competir con la carga de la página. Si falla, Kudos funciona igual.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch(() => undefined);
  });
}

// Al acabar la sesión, por la vía que sea (cerrarla, un 401 o borrar la cuenta), este navegador deja de recibir avisos
// push. También al entrar: si aquella vez falló, la suscripción no pasa a la cuenta siguiente. No retiene nada.
useSessionStore.subscribe((state, previous) => {
  if (selectUserId(state) !== selectUserId(previous)) unsubscribeFromPush().catch(() => undefined);
});

// Se crea antes del primer render: los *loaders* de la ruta de entrada (la ficha pide su ítem) empiezan ya.
const router = createBrowserRouter(routes);

// Al tocar un aviso push con Kudos ya abierto, el service worker manda la ruta de su página.
navigator.serviceWorker?.addEventListener('message', ({data}) => router.navigate(data.path));

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <AppProviders>
      <RouterProvider router={router}/>
    </AppProviders>
  </React.StrictMode>,
);
