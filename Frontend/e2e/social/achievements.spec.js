import { test, expect, CONNECTED, connectPeople, createVoter, expectAccessible, login, patchJson, registerUser, storeMode } from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

const badges = (page) => page.getByRole('region', { name: 'Insignias' });
const badge = (page, name) => badges(page).getByRole('listitem').filter({ has: page.getByRole('heading', { name, exact: true }) });
const toast = (page, text) => page.getByRole('status').filter({ hasText: text });

// Quien mira y otra persona que ya quiere conectar: solo le falta pulsar el botón de su comparación.
const almostConnected = async () => {
  const [viewer, other] = await Promise.all([createVoter(CONNECTED), createVoter(CONNECTED)]);
  await other.api.post(`/connections/${viewer.id}`);
  const { code } = await other.api.post('/profile/comparison-link');
  return { viewer, connect: async (page) => {
    await page.goto(`/comparar/${code}`);
    await page.getByRole('button', { name: `Conectar: ${other.username}` }).click();
  } };
};

test('ganar una insignia: se celebra aparte de los kudos, el aviso lleva al perfil y el público enseña solo las ganadas', async ({ page }) => {
  const { viewer, connect } = await almostConnected();
  await login(page, viewer);

  await test.step('sin insignias, el perfil público no tiene la sección', async () => {
    await page.goto(`/u/${viewer.username}`);
    await expect(page.getByText('Nivel 1 · Espectador')).toBeVisible();
    await expect(badges(page)).toHaveCount(0);
  });

  await test.step('conectar da kudos e insignia: dos avisos, ninguno repetido', async () => {
    await connect(page);
    await expect(toast(page, 'Habéis conectado.')).toContainText('kudos');
    await expect(toast(page, 'Has ganado una insignia')).toHaveText('Has ganado una insigniaLa insignia «Alma gemela» ya es tuya.');
    await expect(toast(page, 'Has ganado una insignia')).toHaveCount(1);
  });

  await test.step('el aviso de la campana lleva al perfil, con las que faltan y su progreso', async () => {
    await page.getByRole('button', { name: /^Notificaciones/ }).click();
    await page.getByRole('button', { name: /La insignia «Alma gemela» ya es tuya/ }).click();
    await expect(page).toHaveURL(/\/profile$/);
    await expect(badges(page).getByRole('listitem')).toHaveCount(8);
    await expect(badge(page, 'Alma gemela')).toContainText('Conseguida el');
    await expect(badge(page, 'Trotamundos')).toContainText('Valora 25 destinos.');
    await expect(badge(page, 'Trotamundos')).toContainText('Llevas 0 de 25');
    await expect(page.getByRole('progressbar', { name: 'Siguiente nivel: Aficionado' })).toBeVisible();
  });

  await test.step('al volver a cargar no se celebra otra vez', async () => {
    const loaded = page.waitForResponse(`${API_URL}/api/notifications*`);
    await page.reload();
    await loaded;
    await expect(badge(page, 'Alma gemela')).toBeVisible();
    await expect(toast(page, 'Has ganado una insignia')).toHaveCount(0);
  });

  await page.goto(`/u/${viewer.username}`);
  await expect(badges(page).getByRole('listitem')).toHaveText(['Alma gemelaConecta con alguien por primera vez.']);
});

const mockDailyReward = (page, onClaim) => page.route(`${API_URL}/api/profile/daily-claim`, async (route) => {
  onClaim?.();
  await route.fulfill({
    json: {
      data: { status: 'claimed', kudos: 510, streak: 1 },
      meta: { server_date: '2000-01-01', is_new_record: false, kudos_awarded: 20, base_kudos: 20, multiplier: 1, is_critical: false },
    },
  });
});

test('el nivel que llega con la recompensa diaria se celebra al cerrarla', async ({ page }) => {
  const levelReached = {
    id: 'level', kind: 'level_reached', is_read: false, read_at: null, created_at: '2030-01-01T00:00:00+00:00',
    data: { kind: 'level_reached', title: 'Has subido de nivel', message: 'Ya eres «Aficionado».', url: '/profile', level: 2 },
  };
  let claimed = false;
  await mockDailyReward(page, () => { claimed = true; });
  await patchJson(page, `${API_URL}/api/notifications*`, (notifications) => {
    if (claimed) notifications.unshift(levelReached);
  });
  // La primera lista tarda más que el cobro: si no se espera a tenerla, trae ya el nivel y parece que estaba al entrar.
  await page.route(`${API_URL}/api/notifications*`, async (route) => {
    await new Promise((resolve) => { setTimeout(resolve, 1000); });
    await route.fallback();
  }, { times: 1 });
  const refreshed = page.waitForResponse(async (response) => response.url().includes('/api/notifications') && (await response.text()).includes('level_reached'));
  await login(page, await registerUser());

  const reward = page.getByRole('dialog', { name: 'Recompensa diaria' });
  await expect(reward).toBeVisible();
  await refreshed;
  await expect(toast(page, 'Has subido de nivel')).toHaveCount(0);
  await reward.getByRole('button', { name: 'Cerrar modal' }).click();
  await expect(toast(page, 'Has subido de nivel')).toHaveText('Has subido de nivelYa eres «Aficionado».');
});

test('sin poder cargar los avisos, la recompensa diaria se cobra igual', async ({ page }) => {
  await mockDailyReward(page);
  await page.route(`${API_URL}/api/notifications*`, (route) => route.fulfill({ status: 500, json: { message: 'Error' } }));
  await login(page, await registerUser());
  await expect(page.getByRole('dialog', { name: 'Recompensa diaria' })).toBeVisible();
});

for (const mode of ['light', 'dark']) {
  test(`los perfiles con insignias pasan axe y caben a 320 px (${mode})`, async ({ page, browser }) => {
    await storeMode(page, mode);
    const { ana } = await connectPeople({ page, browser });
    await page.setViewportSize({ width: 320, height: 800 });

    for (const path of ['/profile', `/u/${ana.username}`]) {
      await page.goto(path);
      await expect(badge(page, 'Alma gemela')).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth), path).toBe(320);
      await expectAccessible(page, '#contenido');
    }
  });
}

for (const [reducedMotion, animation] of [['no-preference', 'zoomIn'], ['reduce', 'none']]) {
  test(`la medalla de la celebración, con prefers-reduced-motion: ${reducedMotion}`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion });
    const { viewer, connect } = await almostConnected();
    await login(page, viewer);
    await connect(page);
    await expect(toast(page, 'Has ganado una insignia').locator('svg').locator('..')).toHaveCSS('animation-name', animation);
  });
}
