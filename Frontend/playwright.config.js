import { defineConfig, devices } from '@playwright/test';
import { API_URL, APP_URL } from './e2e/support/env.js';

const isCI = Boolean(process.env.CI);

// Tests E2E de los flujos críticos (docs/frontend/e2e.md). Esperan la API ya levantada en API_URL con los
// datos de E2eSeeder; la SPA la compila y la sirve el propio Playwright (webServer) contra esa API.
export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  forbidOnly: isCI,
  retries: isCI ? 1 : 0,
  workers: isCI ? 2 : undefined,
  reporter: isCI ? [['github'], ['list']] : 'list',
  use: {
    baseURL: APP_URL,
    // La traza de cada test fallido queda en test-results/; el CI la sube como artefacto.
    trace: 'retain-on-failure',
    locale: 'es-ES',
    timezoneId: 'Europe/Madrid',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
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
