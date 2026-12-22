import { test, expect, apiSession, login, registerUser } from './support/fixtures.js';
import { API_URL, DRAMA_ITEM_IDS } from './support/env.js';

const CONTENT = '#contenido';

// Cuenta que ha valorado los mismos cinco títulos con un 90: con otra igual, tiene afinidad. `request` guarda una sola
// sesión: hay que cerrarla antes de crear la siguiente.
const createVoter = async (request, settings) => {
  const user = await registerUser(request);
  const api = await apiSession(request, user);
  for (const id of DRAMA_ITEM_IDS) {
    expect((await api.post('/votes', { item_id: id, type: 'vote', rating: 90 })).status()).toBe(201);
  }
  expect((await api.put('/profile', settings)).status()).toBe(200);
  return { ...user, api };
};

const ENABLED = { soulmates_enabled: true, birthdate: '1990-05-01' };

const personCard = (page, name) => page.getByRole('listitem').filter({ has: page.getByRole('heading', { level: 2, name, exact: true }) });

// La recompensa diaria se da por recogida: con el teclado no salta el cierre de fixtures.js.
const skipDailyReward = (page) => page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
  json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
}));

test.beforeEach(({ page }) => skipDailyReward(page));

test('dos personas afines conectan desde «Almas gemelas», y una rompe la conexión', async ({ page, browser, request }) => {
  const other = await createVoter(request, ENABLED);
  expect((await other.api.post('/logout')).ok()).toBe(true);
  const viewer = await createVoter(request, ENABLED);
  const otherContext = await browser.newContext();
  const otherPage = await otherContext.newPage();
  await skipDailyReward(otherPage);
  await login(page, viewer);
  await login(otherPage, other);

  // Pulsar, retirar y volver a pulsar, con el teclado: el foco sigue en el mismo botón.
  await page.goto('/almas-gemelas');
  const card = personCard(page, other.username);
  const connect = card.getByRole('button', { name: `Conectar: ${other.username}` });
  const withdraw = card.getByRole('button', { name: `Retirar interés: ${other.username}` });
  await connect.press('Enter');
  await expect(withdraw).toBeFocused();
  await expect(card.getByText('Si también quiere, os avisaremos.')).toBeVisible();
  await withdraw.press('Enter');
  await expect(connect).toBeFocused();
  await connect.press('Enter');
  await expect(withdraw).toBeFocused();

  // La otra persona no ve nada hasta que pulsa también.
  await otherPage.goto('/conexiones');
  await expect(otherPage.getByRole('heading', { level: 2, name: 'Aún no tienes conexiones' })).toBeVisible();
  await otherPage.locator(CONTENT).getByRole('link', { name: 'Ver «Almas gemelas»' }).click();
  const otherCard = personCard(otherPage, viewer.username);
  await expect(otherCard).toBeVisible();
  await expect(otherCard.getByText('os avisaremos')).toHaveCount(0);
  await otherCard.getByRole('button', { name: `Conectar: ${viewer.username}` }).press('Enter');
  await expect(otherPage.getByText('Habéis conectado.', { exact: true })).toBeVisible();
  await expect(otherCard).toHaveCount(0);
  await expect(otherPage.locator(`${CONTENT} [tabindex="-1"]`).first()).toBeFocused();

  // El aviso lleva a las conexiones, porque el perfil es privado.
  await page.reload();
  await expect(card).toHaveCount(0);
  await page.getByRole('button', { name: /^Notificaciones/ }).click();
  await page.getByText(`${other.username} y tú habéis conectado.`).click();
  await expect(page).toHaveURL(/\/conexiones$/);
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
  await expect(card.getByText('% de afinidad')).toBeVisible();

  // Se puede reportar aunque el perfil sea privado.
  await card.getByRole('button', { name: `Más opciones del perfil de ${other.username}` }).press('Enter');
  await page.getByRole('menuitem', { name: 'Reportar' }).press('Enter');
  const report = page.getByRole('dialog');
  await report.getByRole('radio').first().check();
  await report.getByRole('button', { name: /reporte/i }).click();
  await expect(report).toBeHidden();

  await card.getByRole('button', { name: `Romper conexión: ${other.username}` }).press('Enter');
  const breaking = page.getByRole('dialog', { name: `¿Romper la conexión con ${other.username}?` });
  await breaking.getByRole('button', { name: 'Romper conexión' }).press('Enter');
  await expect(card).toHaveCount(0);
  await expect(page.locator(`${CONTENT} [tabindex="-1"]`).first()).toBeFocused();

  // Quien rompe deja de salirle a la otra persona, que no recibe ningún aviso.
  await otherPage.goto('/conexiones');
  await expect(otherPage.getByRole('heading', { level: 2, name: 'Aún no tienes conexiones' })).toBeVisible();
  await otherPage.goto('/almas-gemelas');
  await expect(otherPage.getByRole('button', { name: 'Desactivar' })).toBeVisible();
  await expect(otherPage.locator(CONTENT).getByText('Cargando...')).toHaveCount(0);
  await expect(otherCard).toHaveCount(0);
  await otherContext.close();
});

test('desde una comparación se pide la fecha, se conecta y se bloquea desde la conexión', async ({ page, request }) => {
  const inviter = await createVoter(request, ENABLED);
  const { data: { code } } = await (await inviter.api.post('/profile/comparison-link')).json();
  expect((await inviter.api.post('/logout')).ok()).toBe(true);
  const viewer = await createVoter(request, {});

  await login(page, viewer);
  await page.goto(`/comparar/${code}`);
  const section = page.getByRole('region', { name: `Conectar con ${inviter.username}` });
  const connect = section.getByRole('button', { name: `Conectar: ${inviter.username}` });
  await connect.press('Enter');
  await expect(section).toBeFocused();
  await section.getByLabel('Fecha de nacimiento').fill('1992-03-04');
  await section.getByRole('button', { name: 'Activar «Almas gemelas»' }).press('Enter');
  await expect(section).toBeFocused();
  await connect.press('Enter');
  await expect(section.getByRole('button', { name: `Retirar interés: ${inviter.username}` })).toBeFocused();

  // Quien invita pulsa también desde «Almas gemelas».
  expect((await viewer.api.post('/logout')).ok()).toBe(true);
  const inviterApi = await apiSession(request, inviter);
  const viewerId = await page.evaluate(() => JSON.parse(localStorage.getItem('kudos_session')).state.user.id);
  const response = await inviterApi.post(`/connections/${viewerId}`);
  expect((await response.json()).data.status).toBe('connected');

  await page.reload();
  await expect(section.getByText(`${inviter.username} y tú habéis conectado.`)).toBeVisible();
  await section.getByRole('link', { name: 'Ver conexiones' }).click();
  const card = personCard(page, inviter.username);
  await card.getByRole('button', { name: `Más opciones del perfil de ${inviter.username}` }).press('Enter');
  await page.getByRole('menuitem', { name: 'Bloquear' }).press('Enter');
  await page.getByRole('dialog').getByRole('button', { name: 'Bloquear', exact: true }).press('Enter');
  await expect(page.getByRole('heading', { level: 2, name: 'Aún no tienes conexiones' })).toBeVisible();
  await expect(page.locator(`${CONTENT} [tabindex="-1"]`).first()).toBeFocused();
});
