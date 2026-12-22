import { test, expect, apiSession, createVoter, login, skipDailyReward } from './support/fixtures.js';
import { ADMIN_USER, API_URL } from './support/env.js';

// Con 15 o 16 años, para no llenar la primera página de «Almas gemelas» de los tests que la miran, que son de adultos.
const ENABLED = { soulmates_enabled: true, birthdate: `${new Date().getFullYear() - 16}-06-15` };
// Un mensaje llega con la siguiente consulta, cada 5 segundos.
const ARRIVES = { timeout: 12_000 };

test.beforeEach(({ page }) => skipDailyReward(page));

const userId = (page) => page.evaluate(() => JSON.parse(localStorage.getItem('kudos_session')).state.user.id);
const openPage = async (browser) => {
  const page = await (await browser.newContext()).newPage();
  await skipDailyReward(page);
  return page;
};

// Dos personas conectadas, cada una con su sesión en su página. `ana` es la de `request`.
const connectPeople = async ({ page, browser, request }) => {
  const berto = await createVoter(request, ENABLED);
  expect((await berto.api.post('/logout')).ok()).toBe(true);
  const ana = await createVoter(request, ENABLED);
  const bertoPage = await openPage(browser);
  await login(page, ana);
  await login(bertoPage, berto);
  ana.id = await userId(page);
  berto.id = await userId(bertoPage);

  expect((await ana.api.post(`/connections/${berto.id}`)).status()).toBe(200);
  expect((await ana.api.post('/logout')).ok()).toBe(true);
  const bertoApi = await apiSession(request, berto);
  expect((await (await bertoApi.post(`/connections/${ana.id}`)).json()).data.status).toBe('connected');
  expect((await bertoApi.post('/logout')).ok()).toBe(true);
  ana.api = await apiSession(request, ana);
  return { ana, berto, bertoPage };
};

const field = (page) => page.getByRole('textbox', { name: /^Mensaje para/ });
const messages = (page) => page.getByRole('group', { name: 'Mensajes' });
const message = (page, text) => messages(page).getByRole('listitem').filter({ hasText: text });

test('dos personas hablan, y un mensaje fallido se reintenta sin duplicarse', async ({ page, browser, request }) => {
  const { ana, berto, bertoPage } = await connectPeople({ page, browser, request });

  // Desde la conexión, con una frase hecha de una coincidencia que se copia sin enviarse.
  await page.goto('/conexiones');
  await page.getByRole('link', { name: `Escribir a ${berto.username}` }).click();
  await expect(page).toHaveURL(new RegExp(`/mensajes/${berto.id}$`));
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
  await expect(messages(page).getByText('No compartas datos personales')).toBeVisible();
  const phrases = messages(page).getByRole('button', { name: /«Drama E2E \d»/ });
  await expect(phrases).toHaveCount(3);
  const phrase = await phrases.first().textContent();
  await phrases.first().press('Enter');
  await expect(field(page)).toBeFocused();
  await expect(field(page)).toHaveValue(phrase);
  await expect(messages(page).getByRole('listitem').filter({ hasText: 'Tú:' })).toHaveCount(0);

  await field(page).press('Enter');
  await expect(message(page, phrase)).toBeVisible();
  await expect(field(page)).toHaveValue('');
  await expect(messages(page).getByText('No compartas datos personales')).toHaveCount(0);

  // La otra persona lo ve en la cabecera y en la lista. Al abrirlo deja de estar sin leer.
  await bertoPage.goto('/');
  await bertoPage.getByRole('link', { name: 'Mensajes, 1 sin leer' }).click();
  await bertoPage.getByRole('list', { name: 'Conversaciones' }).getByRole('link', { name: ana.username }).click();
  await expect(message(bertoPage, phrase)).toBeVisible();
  await expect(bertoPage.getByRole('banner').getByRole('link', { name: 'Mensajes', exact: true })).toBeVisible();

  // Lo que llega es texto, se anuncia y no mueve el foco.
  const plainText = '<b>Hola</b> https://ejemplo.test';
  await field(bertoPage).fill(plainText);
  await bertoPage.getByRole('button', { name: 'Enviar' }).click();
  await expect(message(page, plainText)).toBeVisible(ARRIVES);
  await expect(messages(page).getByRole('link')).toHaveCount(0);
  await expect(page.locator('[aria-live="polite"]').getByText(`${berto.username}: ${plainText}`)).toBeAttached();
  await expect(field(page)).toBeFocused();

  // El primer envío no llega a la API. El segundo sí, pero se pierde la respuesta: la API recibe dos veces el mismo.
  const url = `${API_URL}/api/conversations/${berto.id}/messages`;
  await page.route(url, (route) => (route.request().method() === 'POST' ? route.abort() : route.fallback()));
  await field(page).fill('Este falla');
  await field(page).press('Enter');
  const retry = page.getByRole('button', { name: 'Reintentar el envío: Este falla' });
  await expect(retry).toBeVisible();
  await expect(message(page, 'Este falla').getByRole('alert')).toContainText('No se ha podido enviar');
  await page.unroute(url);
  await page.route(url, async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    await route.fetch();
    return route.fetch().then((response) => route.fulfill({ response }));
  });
  await retry.press('Enter');
  await expect(message(page, 'Este falla').getByRole('button', { name: /^Eliminar mensaje/ })).toBeVisible(ARRIVES);
  await expect(message(page, 'Este falla')).toHaveCount(1);
  await expect(message(bertoPage, 'Este falla')).toBeVisible(ARRIVES);
  await expect(message(bertoPage, 'Este falla')).toHaveCount(1);

  // Al borrar uno propio, el foco se queda en los mensajes.
  await page.getByRole('button', { name: 'Eliminar mensaje: Este falla' }).press('Enter');
  await page.getByRole('dialog').getByRole('button', { name: 'Eliminar' }).press('Enter');
  await expect(message(page, 'Este falla')).toHaveCount(0);
  await expect(messages(page)).toBeFocused();
  await bertoPage.reload();
  await expect(message(bertoPage, phrase)).toBeVisible();
  await expect(message(bertoPage, 'Este falla')).toHaveCount(0);
});

test('un mensaje se reporta y se retira, y la conversación se cierra al romper la conexión', async ({ page, browser, request }) => {
  const { ana, berto, bertoPage } = await connectPeople({ page, browser, request });
  for (const body of ['Hola, soy Ana', 'Un mensaje que molesta']) {
    const sent = await ana.api.post(`/conversations/${berto.id}/messages`, { client_id: crypto.randomUUID(), body });
    expect(sent.status()).toBe(201);
  }

  await bertoPage.goto(`/mensajes/${ana.id}`);
  await bertoPage.getByRole('button', { name: 'Reportar mensaje: Un mensaje que molesta' }).press('Enter');
  const report = bertoPage.getByRole('dialog');
  await report.getByRole('radio', { name: 'Acoso' }).check();
  await report.getByRole('button', { name: /reporte/i }).click();
  await expect(report).toBeHidden();

  // La moderación ve el contexto y lo retira. Un mensaje no se puede ocultar.
  const adminPage = await openPage(browser);
  await login(adminPage, ADMIN_USER);
  await adminPage.goto('/admin/reports');
  await adminPage.getByLabel('Tipo de contenido').selectOption('Mensajes');
  const row = adminPage.getByRole('row').filter({ hasText: ana.username });
  await row.getByText('Ver la conversación').click();
  await expect(row.getByRole('listitem').filter({ hasText: 'Hola, soy Ana' })).toBeVisible();
  await expect(row.getByRole('listitem').filter({ hasText: 'Reportado' })).toContainText('Un mensaje que molesta');
  await expect(row.getByRole('button', { name: 'Ocultar' })).toHaveCount(0);
  await row.getByRole('button', { name: 'Eliminar' }).click();
  const resolving = adminPage.getByRole('dialog');
  await resolving.getByLabel(/Motivo para el autor/).fill('Es acoso.');
  await resolving.getByRole('button', { name: 'Eliminar' }).click();
  await expect(row).toHaveCount(0);

  await page.goto(`/mensajes/${berto.id}`);
  await expect(message(page, 'Hola, soy Ana')).toBeVisible();
  await expect(message(page, 'Un mensaje que molesta')).toHaveCount(0);

  // Quien rompe vuelve a la lista. A la otra persona no se le dice por qué, y no pierde lo que escribía.
  await field(page).fill('Lo estaba escribiendo');
  await bertoPage.getByRole('button', { name: `Más opciones de la conversación con ${ana.username}` }).press('Enter');
  await bertoPage.getByRole('menuitem', { name: 'Romper conexión' }).press('Enter');
  await bertoPage.getByRole('dialog').getByRole('button', { name: 'Romper conexión' }).press('Enter');
  await expect(bertoPage).toHaveURL(/\/mensajes$/);
  await expect(bertoPage.getByRole('heading', { level: 2, name: 'Aún no tienes conversaciones' })).toBeVisible();

  await expect(page.getByRole('heading', { level: 2, name: 'Esta conversación ya no está disponible' })).toBeVisible(ARRIVES);
  await expect(page.getByRole('textbox', { name: 'No se ha enviado' })).toHaveValue('Lo estaba escribiendo');
  await expect(message(page, 'Hola, soy Ana')).toHaveCount(0);
});

test('en el móvil se ve una parte cada vez, y al cerrar sesión no queda ningún mensaje', async ({ page, browser, request }) => {
  await page.setViewportSize({ width: 360, height: 740 });
  const { ana, berto, bertoPage } = await connectPeople({ page, browser, request });
  const bodies = Array.from({ length: 15 }, (_, index) => `Mensaje número ${index + 1}`);
  for (const body of bodies) await ana.api.post(`/conversations/${berto.id}/messages`, { client_id: crypto.randomUUID(), body });

  await page.goto('/mensajes');
  await expect(messages(page)).toHaveCount(0);
  await page.getByRole('list', { name: 'Conversaciones' }).getByRole('link', { name: berto.username }).click();
  await expect(page.getByRole('list', { name: 'Conversaciones' })).toHaveCount(0);
  await expect(message(page, 'Mensaje número 15')).toBeInViewport();

  // El teclado encoge la parte visible de la ventana: el campo y el último mensaje siguen dentro.
  await field(page).focus();
  await page.evaluate(() => {
    Object.defineProperty(window.visualViewport, 'height', { configurable: true, value: 400 });
    window.visualViewport.dispatchEvent(new Event('resize'));
  });
  await expect.poll(async () => {
    const box = await field(page).boundingBox();
    return box.y >= 0 && box.y + box.height <= 400;
  }).toBe(true);
  await expect(message(page, 'Mensaje número 15')).toBeInViewport();

  // Leyendo más arriba, un mensaje nuevo no mueve la lista.
  await messages(page).evaluate((list) => { list.scrollTop = 0; });
  await bertoPage.goto(`/mensajes/${ana.id}`);
  await field(bertoPage).fill('Llega abajo');
  await field(bertoPage).press('Enter');
  const newBelow = page.getByRole('button', { name: 'Mensajes nuevos' });
  await expect(newBelow).toBeVisible(ARRIVES);
  expect(await messages(page).evaluate((list) => list.scrollTop)).toBe(0);
  await newBelow.click();
  await expect(message(page, 'Llega abajo')).toBeInViewport();
  await expect(newBelow).toHaveCount(0);

  await page.getByRole('link', { name: 'Volver a mensajes' }).click();
  await expect(page).toHaveURL(/\/mensajes$/);
  await field(bertoPage).fill('Otra persona no puede leerlo');
  await bertoPage.getByRole('button', { name: /Abrir Mi Kudos/ }).click();
  await bertoPage.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await expect(bertoPage.getByRole('heading', { level: 1, name: 'Iniciar sesión' })).toBeVisible();
  const stored = await bertoPage.evaluate(() => JSON.stringify([{ ...localStorage }, { ...sessionStorage }]));
  expect(stored).not.toMatch(/Mensaje número|Llega abajo|Otra persona/);
});

test('si la otra persona borra su cuenta, la conversación se queda sin su nombre, solo para leerla, y se puede borrar', async ({ page, browser, request }) => {
  const { ana, berto, bertoPage } = await connectPeople({ page, browser, request });
  const send = (body) => ana.api.post(`/conversations/${berto.id}/messages`, { client_id: crypto.randomUUID(), body });
  expect((await send('Hola, Berto')).status()).toBe(201);

  await bertoPage.goto(`/mensajes/${ana.id}`);
  await field(bertoPage).fill('Hola, Ana');
  await field(bertoPage).press('Enter');
  await expect(message(bertoPage, 'Hola, Ana').getByRole('button', { name: /^Eliminar mensaje/ })).toBeVisible(ARRIVES);
  await field(bertoPage).fill('Lo estaba escribiendo');

  await page.goto('/profile/privacy');
  await page.getByRole('button', { name: 'Borrar mi cuenta' }).click();
  const deleting = page.getByRole('dialog');
  await expect(deleting).toContainText('conservarán la conversación, sin tu nombre ni tu avatar');
  await deleting.getByRole('button', { name: 'Sí, continuar' }).click();
  await deleting.getByLabel('Contraseña').fill(ana.password);
  await deleting.getByRole('button', { name: 'Borrar definitivamente' }).click();
  await expect(page.getByRole('button', { name: 'Borrar mi cuenta' })).toHaveCount(0);

  // Con la conversación abierta, cambia sola, con el foco en la explicación y sin perder lo que se escribía.
  await expect(bertoPage.getByRole('heading', { level: 2, name: 'Cuenta borrada' })).toBeVisible(ARRIVES);
  await expect(bertoPage.getByText('Puedes leer la conversación, pero no responder.')).toBeFocused();
  await expect(bertoPage.getByRole('textbox', { name: 'No se ha enviado' })).toHaveValue('Lo estaba escribiendo');
  await expect(message(bertoPage, 'Cuenta borrada: Hola, Berto')).toBeVisible();
  await expect(message(bertoPage, 'Tú: Hola, Ana')).toBeVisible();
  await expect(field(bertoPage)).toHaveCount(0);
  await expect(bertoPage.getByRole('button', { name: /^(Más opciones de la conversación|Eliminar mensaje)/ })).toHaveCount(0);
  const conversations = bertoPage.getByRole('list', { name: 'Conversaciones' });
  await expect(conversations.getByRole('link', { name: 'Cuenta borrada' })).toHaveAttribute('aria-current', 'page');
  expect(bertoPage.url()).not.toContain(ana.id);
  // Tampoco en los avisos de la cabecera, que ya estaban cargados.
  await expect(async () => {
    const html = await bertoPage.content();
    expect(html.includes(ana.username) || html.includes(ana.id)).toBe(false);
  }).toPass({ timeout: 10_000 });

  await bertoPage.reload();
  await bertoPage.getByRole('button', { name: 'Reportar mensaje: Hola, Berto' }).click();
  const report = bertoPage.getByRole('dialog');
  await report.getByRole('radio', { name: 'Acoso' }).check();
  await report.getByRole('button', { name: /reporte/i }).click();
  await expect(report).toBeHidden();

  await bertoPage.getByRole('button', { name: 'Borrar conversación' }).click();
  await bertoPage.getByRole('dialog').getByRole('button', { name: 'Borrar' }).click();
  await expect(bertoPage).toHaveURL(/\/mensajes$/);
  await expect(bertoPage.getByRole('heading', { level: 2, name: 'Aún no tienes conversaciones' })).toBeVisible();
});
