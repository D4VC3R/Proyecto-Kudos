import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';
import { rename } from 'node:fs/promises';

/**
 * Publica la SPA como `dist/app.html` en lugar de `dist/index.html`. Vercel sirve los archivos antes que las
 * reescrituras: con un `index.html` estático, la regla de `/` de `vercel.json` (la portada para los rastreadores)
 * nunca se aplicaría. La regla `/(.*)` responde con `app.html` a todo lo demás.
 */
function spaAsAppHtml() {
  let outDir;
  let isBuild = false;

  return {
    name: 'spa-as-app-html',
    configResolved(config) {
      isBuild = config.command === 'build';
      outDir = path.resolve(config.root, config.build.outDir);
    },
    async closeBundle() {
      // El servidor de desarrollo también llama a este hook al cerrarse, y entonces no hay nada que renombrar.
      if (!isBuild) return;
      await rename(path.join(outDir, 'index.html'), path.join(outDir, 'app.html'));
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

export default defineConfig(() => {
  return {
    plugins: [react(), spaAsAppHtml()],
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
      rollupOptions: {
        output: {
          manualChunks: {
            'vendor-react': ['react', 'react-dom', 'react-router-dom'],
            'vendor-utils': ['framer-motion', '@tanstack/react-query', 'axios'],
            'vendor-ui': ['lucide-react', 'react-hot-toast']
          }
        }
      }
    }
  };
});