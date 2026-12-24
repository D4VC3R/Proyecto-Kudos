import { test, expect, apiSession, login, registerUser } from '../support/fixtures.js';
import { API_URL, LIST_ITEM } from '../support/env.js';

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

test('un modal abierto justo después de cerrar otro conserva su contenido', async ({ page }) => {
  await page.getByRole('button', { name: 'Nueva lista' }).click();
  await page.getByRole('dialog').getByLabel('Título').fill('Lista reabierta E2E');
  await page.getByRole('dialog').getByRole('button', { name: 'Crear lista' }).click();
  await page.getByRole('button', { name: 'Eliminar «Lista reabierta E2E»' }).click();
  const dialog = page.getByRole('dialog', { name: 'Eliminar lista' });
  await expect(dialog).toBeVisible();

  // Se cierra y se reabre en fotogramas seguidos, mientras aún dura la animación de salida.
  await page.evaluate(async () => {
    document.querySelector('dialog[open] [aria-label="Cerrar modal"]').click();
    await new Promise((resolve) => requestAnimationFrame(resolve));
    document.querySelector('[aria-label="Eliminar «Lista reabierta E2E»"]').click();
  });

  // Lo que se comprueba es que no se vacíe después: por eso se espera un tiempo y no a que aparezca algo.
  await page.waitForTimeout(500);
  await expect(dialog).toContainText('"Lista reabierta E2E"');
});

// Una lista no listada de otra cuenta, abierta en su página: tiene el menú «⋯ → Reportar».
const openForeignList = async (page, request) => {
  const other = await registerUser(request);
  const api = await apiSession(request, other);
  const created = await api.post('/profile/lists', { title: 'Lista ajena E2E', visibility: 'unlisted' });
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

// Pulsa «Cerrar modal» y comprueba que, al cerrarse, el diálogo sigue en el documento con su transición en curso: si
// quien lo usa lo desmontara al cerrarlo, desaparecería de golpe, sin animación de salida.
const expectAnimatedClose = async (page, dialog) => {
  await dialog.evaluate((element) => {
    element.addEventListener('close', () => {
      window.__modalClose = { connected: element.isConnected, animations: element.getAnimations().length };
    }, { once: true });
  });
  await dialog.getByRole('button', { name: 'Cerrar modal' }).click();
  const closing = await (await page.waitForFunction(() => window.__modalClose)).jsonValue();
  expect(closing.connected).toBe(true);
  expect(closing.animations).toBeGreaterThan(0);
  await expect(dialog).toBeHidden();
};

test('la recompensa diaria se cierra con su animación de salida y su fondo no se desenfoca', async ({ page }) => {
  // Aquí la recompensa sí se abre: se quita el cierre automático de fixtures.js.
  const dialog = page.getByRole('dialog', { name: 'Recompensa diaria' });
  await page.removeLocatorHandler(dialog);
  await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
    json: {
      data: { status: 'claimed', kudos: 20, streak: 1 },
      meta: {
        server_date: '2000-01-01', is_new_record: false, kudos_awarded: 20, base_kudos: 20, multiplier: 1, is_critical: false,
      },
    },
  }));
  await page.reload();
  await expect(dialog).toBeVisible();

  // Un `backdrop-filter` sobre el fondo, que ocupa toda la ventana, se vuelve a calcular en cada fotograma del
  // fundido y lo hace ir a tirones.
  expect(await dialog.evaluate((element) => getComputedStyle(element, '::backdrop').backdropFilter)).toBe('none');

  await expectAnimatedClose(page, dialog);
});

test('«Añadir a una lista» se cierra con su animación de salida', async ({ page }) => {
  await page.goto(`/${LIST_ITEM.category}/item/${LIST_ITEM.id}`);
  await page.getByRole('button', { name: 'Añadir a lista' }).click();
  const dialog = page.getByRole('dialog', { name: 'Añadir a una lista' });
  await expect(dialog.getByText(LIST_ITEM.name)).toBeVisible();

  await expectAnimatedClose(page, dialog);

  // Y se vuelve a abrir con el contenido del ítem.
  await page.getByRole('button', { name: 'Añadir a lista' }).click();
  await expect(dialog.getByText(LIST_ITEM.name)).toBeVisible();
});
