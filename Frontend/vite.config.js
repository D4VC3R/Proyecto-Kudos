import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import path from 'node:path';
import { rename } from 'node:fs/promises';

/**
 * Publica la SPA como `dist/app.html` en lugar de `dist/index.html`. Vercel sirve los archivos antes que las
 * reescrituras: con un `index.html` estático, la regla de `/` de `vercel.json` (la portada para los rastreadores)
 * nunca se aplicaría. La regla `/(.*)` responde con `app.html` a todo lo demás.
 */
export function spaAsAppHtml() {
  return {
    name: 'spa-as-app-html',
    // Solo se llama cuando el build ha escrito `dist/`. `closeBundle` llega también si el build falla, y entonces el
    // `ENOENT` del renombrado tapaba el error real, y al cerrar el servidor de desarrollo, que no escribe nada.
    async writeBundle({ dir }) {
      await rename(path.join(dir, 'index.html'), path.join(dir, 'app.html'));
    },
    // `pnpm preview` sirve `dist/`: sin `index.html`, las rutas de la SPA se reescriben a `app.html`.
    configurePreviewServer(server) {
      server.middlewares.use((req, _res, next) => {
        const isDocument = (req.headers.accept ?? '').includes('text/html');
        if (isDocument && req.url && !path.extname(req.url.split('?')[0])) req.url = '/app.html';
        next();
      });
    },
  };
}

/** Captura los módulos de esos paquetes de `node_modules`, y no los de otros cuyo nombre empieza igual. */
function nodeModules(...packages) {
  const sep = '[\\\\/]';
  const names = packages.map((name) => name.replace('/', sep));
  return new RegExp(`${sep}node_modules${sep}(?:${names.join('|')})${sep}`);
}

export default defineConfig(() => {
  return {
    plugins: [react(), tailwindcss(), spaAsAppHtml()],
    server: {
      host: '0.0.0.0',
      port: 5174,
      strictPort: true,
      hmr: {
        host: 'localhost',
        port: 5174,
      },
    },
    preview: {
      host: '0.0.0.0',
      port: 4174,
      strictPort: true,
    },
    build: {
      // Baseline Widely available a 2025-05-01, escrito a mano porque cada versión mayor de Vite mueve su valor por
      // defecto: en Vite 7 coincidía con este, y Vite 8 lo sube a Chrome 111 y Safari 16.4. Debe coincidir con
      // `browserslist` de `package.json` (docs/frontend/arquitectura.md §6).
      target: ['chrome107', 'edge107', 'firefox104', 'safari16'],
      rolldownOptions: {
        output: {
          // Vite 8 quita al minificar los comentarios de licencia (`@license`, `/*!`) de las dependencias, y son el
          // aviso que piden las licencias MIT e ISC (React, lucide-react…).
          comments: { legal: true },
          // Van los paquetes que hay en el chunk, no solo los que importa Kudos: la forma de objeto de `manualChunks`
          // de Rollup arrastraba sus dependencias, y un grupo de Rolldown deja en `index` las que no nombra
          // (`react-router` detrás de `react-router-dom`, `@tanstack/query-core` detrás de React Query).
          codeSplitting: {
            groups: [
              // Desde React 19 el renderizador vive en `react-dom/client`, que es parte del paquete `react-dom`.
              { name: 'vendor-react', test: nodeModules('react', 'react-dom', 'scheduler', 'react-router', 'react-router-dom') },
              // motion no va aquí: solo lo usan piezas perezosas (`MotionScope`) y Rolldown lo deja en su propio chunk.
              { name: 'vendor-utils', test: nodeModules('@tanstack/react-query', '@tanstack/query-core', 'axios') },
              { name: 'vendor-ui', test: nodeModules('lucide-react', 'react-hot-toast') },
              // El resto de la carga inicial va junto en `index`. Sin este grupo, Rolldown saca a chunks propios lo que
              // `index` comparte con las páginas perezosas (`tailwind-merge`, `axiosClient`, `clsx`…), y `app.html`
              // los pide igual con `modulepreload`: siete peticiones más para los mismos bytes.
              { name: 'app', tags: ['$initial'] },
            ],
          },
        },
      },
    }
  };
});