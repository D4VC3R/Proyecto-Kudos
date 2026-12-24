import { test, expect, login, registerUser } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, VOTE_ITEM } from '../support/env.js';

const computed = (locator, property) => locator.evaluate((element, name) => getComputedStyle(element)[name], property);

// Lo que se espera con cada preferencia. Con `reduce`, lo decorativo (la cascada de las tarjetas, el crecer del botón
// «Volver arriba», el desplazamiento del `Modal`) no se anima, lo que orienta (el paso de la votación) se queda en un
// fundido, los indicadores de carga giran más despacio y el icono del toast no entra con escala ni giro. Lo que no es movimiento (los fundidos) sigue en los dos.
const CASES = [
  { reducedMotion: 'no-preference', card: 'rise', step: 'rise', spin: '1s', hiddenScale: true, modalTransform: true, toastTransform: true },
  { reducedMotion: 'reduce', card: 'none', step: 'fadeIn', spin: '6s', hiddenScale: false, modalTransform: false, toastTransform: false },
];

for (const expected of CASES) {
  test.describe(`con prefers-reduced-motion: ${expected.reducedMotion}`, () => {
    test.use({ reducedMotion: expected.reducedMotion });

    test('las tarjetas, el botón «Volver arriba» y los indicadores de carga', async ({ page }) => {
      await page.goto(`/${LIST_ITEM.category}/explore`);
      const card = page.locator('[data-item-card]').first();
      await expect(card).toBeVisible();
      expect(await computed(card, 'animationName')).toBe(expected.card);

      // Oculto: con `reduce` no está encogido, pero sigue fundiéndose al aparecer y al irse.
      const scrollTop = page.locator('button[aria-label="Volver arriba"]');
      expect((await computed(scrollTop, 'scale')) !== 'none').toBe(expected.hiddenScale);
      expect(await computed(scrollTop, 'transitionDuration')).toBe('0.2s');

      const spin = await page.evaluate(() => {
        const spinner = document.createElement('div');
        spinner.className = 'animate-spin';
        document.body.append(spinner);
        const { animationName, animationDuration } = getComputedStyle(spinner);
        spinner.remove();
        return { animationName, animationDuration };
      });
      expect(spin).toEqual({ animationName: 'spin', animationDuration: expected.spin });
    });

    test.describe('con sesión', () => {
      // Se da por recogida la recompensa diaria para que no se abra encima de lo que se mide.
      test.beforeEach(async ({ page, request }) => {
        await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
          json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
        }));
        await login(page, await registerUser(request));
      });

      test('el paso de la votación', async ({ page }) => {
        await page.goto(`/${VOTE_ITEM.category}/descubrir`);
        const step = page.getByRole('heading', { level: 2, name: '¿Lo conoces?' }).locator('..');
        await expect(step).toBeVisible();
        expect(await computed(step, 'animationName')).toBe(expected.step);
      });

      test('el toast de votar', async ({ page }) => {
        await page.goto(`/${VOTE_ITEM.category}/descubrir`);
        await page.getByRole('button', { name: /^Sí/ }).click();
        await page.getByRole('slider', { name: 'Tu nota' }).press('End');
        await page.getByRole('button', { name: 'Confirmar 100' }).click();

        // La barra del toast y su icono: sus animaciones CSS siguen en `getAnimations` al terminar (`forwards`).
        const bar = page.getByText('Voto registrado correctamente.').locator('..');
        await expect(bar).toBeVisible();
        const moves = await bar.evaluate((element) => element.getAnimations({ subtree: true })
          .some((animation) => animation.effect.getKeyframes()
            .some((keyframe) => keyframe.transform && keyframe.transform !== 'none')));
        expect(moves).toBe(expected.toastTransform);
      });

      test('el Modal se funde y, sin `reduce`, además se desplaza', async ({ page }) => {
        await page.goto('/mis-listas');
        // Un diálogo cerrado no tiene caja y su `transform` siempre sale `none`: se mide uno que se muestra sin abrirlo.
        const closed = await page.evaluate(() => {
          const probe = document.createElement('dialog');
          probe.className = 'modal';
          probe.style.display = 'block';
          document.body.append(probe);
          const { transform, transitionDuration } = getComputedStyle(probe);
          probe.remove();
          return { transform, transitionDuration };
        });
        expect(closed.transform !== 'none').toBe(expected.modalTransform);
        expect(closed.transitionDuration).toBe('0.2s');

        await page.getByRole('button', { name: 'Nueva lista' }).click();
        const dialog = page.getByRole('dialog', { name: 'Nueva lista' });
        await expect(dialog).toBeVisible();
        await expect.poll(() => computed(dialog, 'opacity')).toBe('1');
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
      });
    });
  });
}
