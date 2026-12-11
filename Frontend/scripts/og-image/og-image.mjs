// Renderiza og-image.html a public/og.png (1200×630). Lo lanza og-image.sh dentro de la imagen de Playwright.
import { chromium } from 'playwright';

const browser = await chromium.launch({ channel: 'chromium' });
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });

await page.goto('file:///src/scripts/og-image/og-image.html', { waitUntil: 'load' });
await page.evaluate(() => document.fonts.ready);

// Sin las fuentes la imagen saldría con las de reserva: mejor fallar.
const missing = await page.evaluate(() =>
  ['700 124px Fraunces', '400 20px Inter'].filter((font) => !document.fonts.check(font)),
);
if (missing.length > 0) {
  await browser.close();
  throw new Error(`Fuentes sin cargar: ${missing.join(', ')}. ¿Están instaladas las dependencias?`);
}

await page.screenshot({ path: '/src/public/og.png' });
await browser.close();
