import { test, expect, apiSession, login, registerUser } from './support/fixtures.js';
import { API_URL, DRAMA_ITEM_IDS } from './support/env.js';

const CONTENT = '#contenido';

// Aviso aprobado: es el consentimiento, y se publica literal.
const NOTICE = 'Otras personas con gustos parecidos verán tu nombre de usuario, tu avatar, vuestra afinidad y algunos títulos en los '
  + 'que coincidís. Si tu perfil es público, también verán tu biografía y un enlace a tu perfil. No verán el resto de tus votos ni tu '
  + 'wishlist. Puedes desactivarlo cuando quieras.';

// Cuenta que ha valorado los mismos cinco títulos con un 90: con otra igual, tiene afinidad.
const createVoter = async (request) => {
  const user = await registerUser(request);
  const api = await apiSession(request, user);
  for (const id of DRAMA_ITEM_IDS) {
    expect((await api.post('/votes', { item_id: id, type: 'vote', rating: 90 })).status()).toBe(201);
  }
  return { ...user, api };
};

const personCard = (page, name) => page.getByRole('listitem').filter({ has: page.getByRole('heading', { level: 2, name, exact: true }) });

// La recompensa diaria se da por recogida: con el teclado no salta el cierre de fixtures.js.
test.beforeEach(async ({ page }) => {
  await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
    json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
  }));
});

test('activar, ver a una persona afín, descartarla y desactivar', async ({ page, request }) => {
  const other = await createVoter(request);
  const settings = { is_public: true, biography: 'Me gustan los dramas.', soulmates_enabled: true, birthdate: '1990-05-01' };
  expect((await other.api.put('/profile', settings)).status()).toBe(200);
  // `request` guarda una sola sesión.
  expect((await other.api.post('/logout')).ok()).toBe(true);
  const viewer = await createVoter(request);

  await login(page, viewer);
  await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Almas gemelas' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Almas gemelas' })).toBeVisible();
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
  await expect(page.getByText(NOTICE, { exact: true })).toBeVisible();

  // Sin la fecha, el navegador no envía el formulario.
  const activate = page.getByRole('button', { name: 'Activar «Almas gemelas»' });
  const birthdate = page.getByLabel('Fecha de nacimiento');
  await activate.click();
  await expect(birthdate).toBeFocused();
  await birthdate.fill('1992-03-04');
  await activate.press('Enter');

  const card = personCard(page, other.username);
  await expect(card).toBeVisible();
  await expect(card.getByText('% de afinidad')).toBeVisible();
  await expect(card.getByText('Me gustan los dramas.')).toBeVisible();
  await expect(card.getByRole('link', { name: other.username })).toHaveAttribute('href', `/u/${other.username}`);
  await expect(card.getByRole('heading', { name: 'Por qué sois afines' })).toBeVisible();
  await expect(activate).toHaveCount(0);
  await expect(page.locator(`${CONTENT} [tabindex="-1"]`).first()).toBeFocused();

  // Cancelar devuelve el foco al botón; descartar se lleva la tarjeta.
  const dismiss = card.getByRole('button', { name: `No me interesa: ${other.username}` });
  const dialog = page.getByRole('dialog', { name: `¿No te interesa ${other.username}?` });
  await dismiss.press('Enter');
  await dialog.getByRole('button', { name: 'Cancelar' }).press('Enter');
  await expect(dismiss).toBeFocused();
  await dismiss.press('Enter');
  await dialog.getByRole('button', { name: 'No me interesa' }).press('Enter');
  await expect(card).toHaveCount(0);
  await expect(page.locator(`${CONTENT} [tabindex="-1"]`).first()).toBeFocused();
  await page.reload();
  await expect(page.getByRole('button', { name: 'Desactivar' })).toBeVisible();
  await expect(page.locator(CONTENT).getByText('Cargando...')).toHaveCount(0);
  await expect(card).toHaveCount(0);

  await page.getByRole('button', { name: 'Desactivar' }).press('Enter');
  const deactivation = page.getByRole('dialog', { name: '¿Desactivar «Almas gemelas»?' });
  await expect(deactivation).toContainText('se romperán tus conexiones');
  await deactivation.getByRole('button', { name: 'Desactivar' }).press('Enter');
  await expect(activate).toBeVisible();
  await expect(birthdate).toHaveValue('1992-03-04');
  await page.reload();
  await expect(activate).toBeVisible();
});

test('sin votos suficientes dice cuántos faltan y qué hacer', async ({ page, request }) => {
  const viewer = await registerUser(request);
  const api = await apiSession(request, viewer);
  expect((await api.put('/profile', { soulmates_enabled: true, birthdate: '1992-03-04' })).status()).toBe(200);

  await login(page, viewer);
  await page.goto('/almas-gemelas');
  await expect(page.getByRole('heading', { level: 2, name: 'Te faltan 5 votos' })).toBeVisible();
  const content = page.locator(CONTENT);
  await expect(content.getByRole('link', { name: 'Votar' })).toHaveAttribute('href', '/descubrir');
  await expect(content.getByRole('link', { name: 'Importar notas' })).toHaveAttribute('href', '/importar');
  await expect(content.getByRole('link', { name: 'Compara tus gustos' })).toHaveAttribute('href', '/profile/compare');
});

test('el perfil pide confirmación si la fecha de nacimiento desactiva «Almas gemelas»', async ({ page, request }) => {
  const viewer = await registerUser(request);
  const api = await apiSession(request, viewer);
  expect((await api.put('/profile', { soulmates_enabled: true, birthdate: '1992-03-04' })).status()).toBe(200);
  const minorBirthdate = `${new Date().getFullYear() - 16}-01-01`;

  await login(page, viewer);
  await page.goto('/profile');
  const birthdate = page.getByRole('textbox', { name: 'Fecha de nacimiento' });
  const save = page.getByRole('button', { name: 'Guardar cambios' });
  const dialog = page.getByRole('dialog', { name: '¿Guardar y desactivar «Almas gemelas»?' });
  const updates = [];
  page.on('request', (sent) => {
    if (sent.method() === 'PUT' && sent.url() === `${API_URL}/api/profile`) updates.push(sent.postDataJSON().birthdate);
  });

  // Otra fecha de mayor de edad se guarda sin preguntar.
  await birthdate.fill('1992-03-05');
  await save.press('Enter');
  await expect(page.getByText('Perfil actualizado correctamente')).toBeVisible();
  await expect(dialog).toBeHidden();

  // Cancelar no guarda nada.
  await birthdate.fill(minorBirthdate);
  await save.press('Enter');
  await expect(dialog).toContainText('solo se puede cambiar una vez');
  await dialog.getByRole('button', { name: 'Cancelar' }).press('Enter');
  await expect(save).toBeFocused();
  expect(updates).toEqual(['1992-03-05']);

  await birthdate.fill('');
  await save.press('Enter');
  await expect(dialog).toContainText('se romperán tus conexiones');
  await dialog.getByRole('button', { name: 'Guardar y desactivar' }).press('Enter');
  await expect(dialog).toBeHidden();
  await expect(save).toBeFocused();
  expect(updates).toEqual(['1992-03-05', null]);

  // Ya desactivado, no hay nada que confirmar.
  await birthdate.fill('1992-03-04');
  await save.press('Enter');
  await expect.poll(() => updates).toEqual(['1992-03-05', null, '1992-03-04']);
  await expect(dialog).toBeHidden();
});
