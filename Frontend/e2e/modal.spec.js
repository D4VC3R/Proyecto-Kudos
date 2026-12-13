import { test, expect, login, registerUser } from './support/fixtures.js';
import { API_URL } from './support/env.js';

// Si el foco está dentro del diálogo. `<body>` también vale: tras el último control, el Tab nativo de un diálogo
// modal pasa a la interfaz del navegador (la barra de direcciones) y vuelve al diálogo, nunca a la página de detrás.
const focusIsContained = (dialog) => dialog.evaluate((element) => {
  const active = document.activeElement;
  return element.contains(active) || active === document.body;
});

// La recompensa diaria se abre sola tras el primer inicio de sesión, en un momento que no se controla: aquí se
// da por recogida para que no se abra encima del modal que se prueba (con el teclado no salta el cierre de
// fixtures.js).
test.beforeEach(async ({ page, request }) => {
  await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
    json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
  }));
  await login(page, await registerUser(request));
  await page.goto('/mis-listas');
});

test('el modal se abre con el teclado, atrapa el foco, se cierra con Escape y devuelve el foco', async ({ page }) => {
  const trigger = page.getByRole('button', { name: 'Nueva lista' });
  await trigger.focus();
  await page.keyboard.press('Enter');

  const dialog = page.getByRole('dialog', { name: 'Nueva lista' });
  await expect(dialog).toBeVisible();
  await expect(dialog.getByRole('heading', { level: 1, name: 'Nueva lista' })).toBeVisible();
  expect(await dialog.evaluate((element) => element.matches(':modal'))).toBe(true);
  expect(await dialog.evaluate((element) => element.contains(document.activeElement))).toBe(true);

  // Centrado en horizontal: el `margin: auto` del navegador que lo centra no lo anula el reset de márgenes.
  const box = await dialog.boundingBox();
  const viewport = page.viewportSize();
  expect(Math.abs(box.x + box.width / 2 - viewport.width / 2)).toBeLessThan(2);

  // El Tab recorre el diálogo y vuelve a su primer control sin pasar por la página.
  const closeButton = dialog.getByRole('button', { name: 'Cerrar modal' });
  await closeButton.focus();
  let wrapped = false;
  for (let i = 0; i < 12 && !wrapped; i += 1) {
    await page.keyboard.press('Tab');
    expect(await focusIsContained(dialog)).toBe(true);
    wrapped = await closeButton.evaluate((element) => element === document.activeElement);
  }
  expect(wrapped).toBe(true);

  // Y hacia atrás, desde el primero, tampoco sale.
  for (let i = 0; i < 3; i += 1) {
    await page.keyboard.press('Shift+Tab');
    expect(await focusIsContained(dialog)).toBe(true);
  }

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(trigger).toBeFocused();
});

test('el clic fuera cierra el modal y, mientras se envía, ni Escape ni el fondo lo cierran', async ({ page }) => {
  const trigger = page.getByRole('button', { name: 'Nueva lista' });
  const dialog = page.getByRole('dialog', { name: 'Nueva lista' });

  await trigger.click();
  await expect(dialog).toBeVisible();
  await page.mouse.click(5, 5);
  await expect(dialog).toBeHidden();
  await expect(trigger).toBeFocused();

  // Se retiene la creación de la lista para ver el modal durante el envío.
  let release;
  const held = new Promise((resolve) => { release = resolve; });
  await page.route(`${API_URL}/api/profile/lists`, async (route) => {
    if (route.request().method() === 'POST') await held;
    await route.continue();
  });

  await trigger.click();
  await dialog.getByLabel('Título').fill('Lista del modal E2E');
  await dialog.getByRole('button', { name: 'Crear lista' }).click();
  await expect(dialog).toHaveAttribute('aria-busy', 'true');

  // Varios Escape seguidos, sin interacción entre medias: el navegador deja de permitir cancelarlos y cierra el
  // diálogo, y el modal se vuelve a abrir.
  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');
  // Se mira `open` y no la visibilidad: un diálogo recién cerrado sigue visible mientras dura su animación de
  // salida. Antes, dos fotogramas para que el navegador procese el cierre y el modal reaccione.
  const isOpen = () => dialog.evaluate((element) => element.open);
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  expect(await isOpen()).toBe(true);
  await page.mouse.click(5, 5);
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  expect(await isOpen()).toBe(true);
  await expect(dialog).toHaveAttribute('aria-busy', 'true');

  release();
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('heading', { name: 'Lista del modal E2E' })).toBeVisible();
});

// Una lista no listada de otra cuenta, abierta en su página: tiene el menú «⋯ → Reportar».
const openForeignList = async (page, request) => {
  const other = await registerUser(request);
  const session = await request.post(`${API_URL}/api/login`, {
    headers: { Accept: 'application/json' },
    data: { email: other.email, password: other.password },
  });
  expect(session.status(), await session.text()).toBe(200);
  const { access_token: token } = (await session.json()).data;
  const created = await request.post(`${API_URL}/api/profile/lists`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    data: { title: 'Lista ajena E2E', visibility: 'unlisted' },
  });
  expect(created.status(), await created.text()).toBe(201);
  await page.goto(`/listas/${(await created.json()).data.slug}`);
};

test('si el disparador desaparece al abrir, el foco vuelve a `returnFocusRef`', async ({ page, request }) => {
  await openForeignList(page, request);

  // «Reportar» es una opción del menú «⋯», que se cierra al abrir el modal: el foco vuelve al botón del menú.
  const menuButton = page.getByRole('button', { name: 'Más opciones del lista' });
  await menuButton.focus();
  await page.keyboard.press('Enter');
  await page.getByRole('menuitem', { name: 'Reportar' }).press('Enter');

  const dialog = page.getByRole('dialog', { name: 'Reportar contenido' });
  await expect(dialog).toBeVisible();
  await expect(page.getByRole('menuitem', { name: 'Reportar' })).toHaveCount(0);

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(menuButton).toBeFocused();
});

test('el error del servidor al reportar se ve dentro del modal', async ({ page, request }) => {
  await openForeignList(page, request);
  const dialog = page.getByRole('dialog', { name: 'Reportar contenido' });

  const report = async () => {
    await page.getByRole('button', { name: 'Más opciones del lista' }).click();
    await page.getByRole('menuitem', { name: 'Reportar' }).click();
    await dialog.getByLabel('Spam o publicidad').check();
    await dialog.getByRole('button', { name: 'Enviar reporte' }).click();
  };

  await report();
  await expect(dialog).toBeHidden();

  // El segundo reporte del mismo contenido es un 409. El toast queda detrás del fondo, en una zona inerte.
  await report();
  await expect(dialog.getByRole('alert')).toHaveText('Ya has reportado este contenido y está pendiente de revisión.');
  await expect(dialog).toBeVisible();
});

test('un `close` que llega con el diálogo ya reabierto no lo cierra', async ({ page }) => {
  // Es lo que pasa con StrictMode en desarrollo: montar, desmontar y montar hace `showModal()`, `close()` y
  // `showModal()`, y el evento `close` llega después, con el diálogo abierto otra vez.
  await page.getByRole('button', { name: 'Nueva lista' }).click();
  const dialog = page.getByRole('dialog', { name: 'Nueva lista' });
  await expect(dialog).toBeVisible();

  await dialog.evaluate((element) => {
    element.close();
    element.showModal();
  });
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  expect(await dialog.evaluate((element) => element.open)).toBe(true);
  await expect(dialog.getByRole('button', { name: 'Crear lista' })).toBeVisible();
});
