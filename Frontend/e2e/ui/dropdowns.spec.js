import { test, expect, apiSession, login, registerUser, userMenuButton } from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

// Los desplegables («Mi Kudos» en escritorio y en el móvil, menú «⋯» de reporte, notificaciones) son `popover="auto"`:
// el navegador los pone en la capa superior y los cierra con Escape y con un clic fuera. Se prueban con el teclado.

const isPopoverOpen = (locator) => locator.evaluate((element) => element.matches(':popover-open'));

// Un clic en el hueco vacío de la cabecera (el espaciador, que no tiene alto): fuera de cualquier desplegable y sin
// navegar a ningún sitio.
const clickOutside = async (page) => {
  const spacer = await page.locator('[data-site-header] .flex-1').boundingBox();
  const header = await page.locator('[data-site-header]').boundingBox();
  await page.mouse.click(spacer.x + 4, header.y + header.height / 2);
};

// La recompensa diaria se abre sola tras el primer inicio de sesión: aquí se da por recogida para que no tape los
// desplegables (con el teclado no salta el cierre de fixtures.js).
test.beforeEach(async ({ page, request }) => {
  await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
    json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
  }));
  await login(page, await registerUser(request));
});

test.describe('en escritorio', () => {
  test.use({ viewport: { width: 1280, height: 720 } });

  test('Mi Kudos: flechas, Inicio, Fin, Escape y Tab', async ({ page }) => {
    const trigger = userMenuButton(page);
    const menu = page.getByRole('menu', { name: 'Mi Kudos' });
    const items = menu.locator('[role^="menuitem"]');

    // Intro abre y enfoca el primer elemento; la flecha arriba da la vuelta hasta el último.
    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(menu).toBeVisible();
    expect(await isPopoverOpen(menu.locator('xpath=..'))).toBe(true);
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(menu.getByRole('menuitem', { name: 'Perfil' })).toBeFocused();
    await page.keyboard.press('ArrowUp');
    await expect(menu.getByRole('menuitem', { name: 'Cerrar sesión' })).toBeFocused();
    await page.keyboard.press('Home');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('End');
    await expect(items.last()).toBeFocused();

    // Escape cierra y devuelve el foco a la píldora.
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');

    // ↑ en la píldora abre por el final; Tab cierra y sigue desde la píldora.
    await page.keyboard.press('ArrowUp');
    await expect(menu.getByRole('menuitem', { name: 'Cerrar sesión' })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(menu).toBeHidden();
    expect(await trigger.evaluate((element) => element.contains(document.activeElement))).toBe(false);

    // Un clic fuera también lo cierra.
    await trigger.click();
    await expect(menu).toBeVisible();
    await clickOutside(page);
    await expect(menu).toBeHidden();
  });

  test('menú «⋯» de reporte: abre en su opción, Escape devuelve el foco y Tab lo cierra', async ({ page, request }) => {
    // Una lista no listada de otra cuenta tiene el menú «⋯ → Reportar».
    const other = await registerUser(request);
    const api = await apiSession(request, other);
    const created = await api.post('/profile/lists', { title: 'Lista de los desplegables E2E', visibility: 'unlisted' });
    expect(created.status(), await created.text()).toBe(201);
    await page.goto(`/listas/${(await created.json()).data.slug}`);

    const trigger = page.getByRole('button', { name: 'Más opciones del lista' });
    const menu = page.getByRole('menu', { name: 'Más opciones del lista' });
    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(menu).toBeVisible();
    expect(await isPopoverOpen(menu)).toBe(true);
    await expect(menu.getByRole('menuitem', { name: 'Reportar' })).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();

    await page.keyboard.press('Enter');
    await expect(menu).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(menu).toBeHidden();
  });

  test('notificaciones: es un panel (no un menú) que se recorre con Tab y se cierra con Escape', async ({ page }) => {
    // Una notificación sin leer: el panel tiene «Marcar todas como leídas» y la propia notificación, enfocables.
    await page.route(`${API_URL}/api/notifications?*`, (route) => route.fulfill({
      json: {
        data: [{
          id: 'e2e-notificacion',
          is_read: false,
          created_at: '2026-01-01T10:00:00Z',
          data: { title: 'Notificación E2E', message: 'Mensaje de prueba' },
        }],
        meta: { unread_count: 1 },
      },
    }));
    await page.reload();

    const trigger = page.getByRole('button', { name: 'Notificaciones, 1 sin leer' });
    const panel = page.locator(`[id="${await trigger.getAttribute('aria-controls')}"]`);

    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(panel).toBeVisible();
    expect(await isPopoverOpen(panel)).toBe(true);
    await expect(panel).not.toHaveAttribute('role', 'menu');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');

    // El panel va justo después de la campana: el Tab entra en él y lo recorre.
    await page.keyboard.press('Tab');
    await expect(panel.getByRole('button', { name: 'Marcar todas como leídas' })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(panel.getByRole('button', { name: /Notificación E2E/ })).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();
    await expect(trigger).toBeFocused();

    // Con Tab desde la última opción sale del panel y lo cierra; un clic fuera también lo cierra.
    await page.keyboard.press('Enter');
    await panel.getByRole('button', { name: /Notificación E2E/ }).focus();
    await page.keyboard.press('Tab');
    await expect(panel).toBeHidden();

    await trigger.click();
    await expect(panel).toBeVisible();
    await clickOutside(page);
    await expect(panel).toBeHidden();
  });
});

test.describe('en el móvil', () => {
  test.use({ viewport: { width: 390, height: 844 } });

  test('la campana deja 16 px o más hasta cada borde', async ({ page }) => {
    // Con texto largo, el panel ocupa todo el ancho que le dejan: se ve si se pega a algún borde.
    await page.route(`${API_URL}/api/notifications?*`, (route) => route.fulfill({
      json: {
        data: [{
          id: 'e2e-notificacion',
          is_read: false,
          created_at: '2026-01-01T10:00:00Z',
          data: { title: 'Notificación E2E', message: 'Un mensaje de prueba lo bastante largo para llenar el ancho del panel' },
        }],
        meta: { unread_count: 1 },
      },
    }));
    await page.reload();

    const trigger = page.getByRole('button', { name: 'Notificaciones, 1 sin leer' });
    const panel = page.locator(`[id="${await trigger.getAttribute('aria-controls')}"]`);
    await trigger.click();
    await expect(panel).toBeVisible();

    const box = await panel.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(16);
    expect(box.x + box.width).toBeLessThanOrEqual(390 - 16);
  });

  test('Mi Kudos: hoja sobre la barra inferior, se recorre con Tab sin atrapar el foco y Escape la cierra', async ({ page }) => {
    const trigger = page.getByRole('button', { name: 'Mi Kudos', exact: true });
    const panel = page.locator(`[id="${await trigger.getAttribute('aria-controls')}"]`);
    const list = panel.getByRole('list', { name: 'Mi Kudos' });

    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(list).toBeVisible();
    expect(await isPopoverOpen(panel)).toBe(true);
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('menu')).toHaveCount(0);

    // Ocupa todo el ancho, justo encima de la barra.
    const barBox = await page.locator('[data-bottom-nav]').boundingBox();
    const panelBox = await panel.boundingBox();
    expect(Math.round(panelBox.y + panelBox.height)).toBe(Math.round(barBox.y));
    expect(Math.round(panelBox.width)).toBe(390);

    // El Tab entra en la hoja y recorre los enlaces.
    await page.keyboard.press('Tab');
    await expect(list.getByRole('link', { name: 'Perfil' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(list).toBeHidden();
    await expect(trigger).toBeFocused();

    // Sin trampa de foco: antes del botón, Shift+Tab sale de la hoja y la cierra. Un clic fuera, también.
    await page.keyboard.press('Enter');
    await expect(list).toBeVisible();
    await page.keyboard.press('Shift+Tab');
    await expect(list).toBeHidden();
    await trigger.click();
    await expect(list).toBeVisible();
    await clickOutside(page);
    await expect(list).toBeHidden();
  });

  test('Mi Kudos se cierra aunque el foco salga antes de que la página sepa que se ha abierto', async ({ page }) => {
    const trigger = page.getByRole('button', { name: 'Mi Kudos', exact: true });
    const panel = page.locator(`[id="${await trigger.getAttribute('aria-controls')}"]`);

    // Todo en la misma tarea: el evento `toggle` del popover llega después, como con un Tab muy rápido.
    const wasOpen = await trigger.evaluate((button) => {
      button.focus();
      button.click();
      document.querySelector('[data-bottom-nav] a[href="/ranking"]').focus();
      return document.getElementById(button.getAttribute('aria-controls')).matches(':popover-open');
    });
    expect(wasOpen).toBe(true);
    await expect(panel).toBeHidden();
  });
});

// Popover y los invoker commands son mejora progresiva: sin ellos, los desplegables siguen funcionando.
for (const { title, missing, popovers } of [
  { title: 'sin invoker commands (con `popovertarget`)', missing: ['HTMLButtonElement.prototype.command'], popovers: true },
  { title: 'sin popover (con estado de React)', missing: ['HTMLElement.prototype.popover', 'HTMLButtonElement.prototype.command'], popovers: false },
]) {
  test.describe(title, () => {
    const removeApis = async (page) => {
      await page.addInitScript((paths) => {
        paths.forEach((path) => {
          const [owner, , property] = path.split('.');
          delete window[owner].prototype[property];
        });
      }, missing);
      await page.reload();
    };

    test('Mi Kudos de escritorio se abre y se cierra con Escape y al salir el foco', async ({ page }) => {
      await removeApis(page);

      const trigger = userMenuButton(page);
      await expect(trigger).not.toHaveAttribute('commandfor');
      if (popovers) await expect(trigger).toHaveAttribute('popovertarget');
      else await expect(page.locator('[popover]')).toHaveCount(0);
      const menu = page.getByRole('menu', { name: 'Mi Kudos' });
      await trigger.focus();
      await page.keyboard.press('Enter');
      await expect(menu.getByRole('menuitem', { name: 'Perfil' })).toBeFocused();
      await page.keyboard.press('Escape');
      await expect(menu).toBeHidden();
      await expect(trigger).toBeFocused();

      await trigger.click();
      await expect(menu).toBeVisible();
      await page.getByRole('link', { name: 'Kudos, ir a la portada' }).focus();
      await expect(menu).toBeHidden();
    });

    test.describe('en el móvil', () => {
      test.use({ viewport: { width: 390, height: 844 } });

      test('las hojas de Mi Kudos y de Buscar se abren y se cierran con Escape y al salir el foco', async ({ page }) => {
        await removeApis(page);

        const trigger = page.getByRole('button', { name: 'Mi Kudos', exact: true });
        const list = page.getByRole('list', { name: 'Mi Kudos' });
        await trigger.focus();
        await page.keyboard.press('Enter');
        await expect(list).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(list).toBeHidden();
        await expect(trigger).toBeFocused();

        await page.keyboard.press('Enter');
        await expect(list).toBeVisible();
        await page.keyboard.press('Shift+Tab');
        await expect(list).toBeHidden();

        const search = page.getByRole('button', { name: 'Buscar', exact: true });
        const field = page.getByRole('combobox', { name: 'Buscar en Kudos' });
        await search.click();
        await expect(field).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(field).toBeHidden();
        await expect(search).toBeFocused();
      });
    });
  });
}
