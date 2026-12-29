import { defineConfig, devices } from '@playwright/test';
import { API_URL, APP_URL } from './e2e/support/env.js';

const isCI = Boolean(process.env.CI);

// El navegador solo habla con la SPA y con la API de los E2E: no encuentra ningún otro host (TMDB, IGDB, mapas, imágenes
// remotas), para que ningún test dependa de un servicio externo ni lo llame. No se corta con `context.route`: al quitar
// las rutas de una página con una petición en curso, Playwright se la pasa dos veces a la del contexto y el test falla.
const HOST_RULES = ['MAP * ~NOTFOUND', ...[API_URL, APP_URL].map((url) => `EXCLUDE ${new URL(url).hostname}`)].join(', ');

// Tests E2E de los flujos críticos (docs/frontend/e2e.md). Esperan la API ya levantada en API_URL con los
// datos de E2eSeeder; la SPA la compila y la sirve el propio Playwright (webServer) contra esa API.
export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  forbidOnly: isCI,
  retries: isCI ? 1 : 0,
  workers: 4,
  reporter: isCI ? [['github'], ['list']] : 'list',
  use: {
    baseURL: APP_URL,
    // La traza de cada test fallido queda en test-results/; el CI la sube como artefacto.
    trace: 'retain-on-failure',
    locale: 'es-ES',
    timezoneId: 'Europe/Madrid',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'], launchOptions: { args: [`--host-resolver-rules=${HOST_RULES}`] } } },
  ],
  webServer: {
    // En dist-e2e/ para no pisar la compilación normal (dist/), que apunta a otra API.
    command: 'pnpm exec vite build --outDir dist-e2e --emptyOutDir && pnpm exec vite preview --outDir dist-e2e --host 127.0.0.1 --port 4174 --strictPort',
    // La SPA se publica como app.html (vite.config.js) y `/` solo se reescribe a ella para los navegadores.
    url: `${APP_URL}/app.html`,
    reuseExistingServer: false,
    timeout: 120_000,
    env: {
      VITE_API_URL: `${API_URL}/api`,
      VITE_STORAGE_URL: `${API_URL}/storage/`,
    },
  },
});
