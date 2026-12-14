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

// Al arrancar, y no solo antes del login: una sesión que ya estaba abierta también necesita la cookie XSRF-TOKEN
// para su primera petición que escribe. No retiene el render: las lecturas no la necesitan.
fetchCsrfCookie();

// Se crea antes del primer render: los *loaders* de la ruta de entrada (la ficha pide su ítem) empiezan ya.
const router = createBrowserRouter(routes);

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <AppProviders>
      <RouterProvider router={router}/>
    </AppProviders>
  </React.StrictMode>,
);
