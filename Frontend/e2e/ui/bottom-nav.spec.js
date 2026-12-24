import { test, expect, login, registerUser, userMenuButton, userPill } from '../support/fixtures.js';
import { API_URL, LIST_ITEM } from '../support/env.js';

// La navegación principal: la barra inferior del móvil, «Mi Kudos», el tema en el pie y Ctrl+K.

const MOBILE = { width: 390, height: 844 };

const bar = (page) => page.locator('[data-bottom-nav]');
const searchField = (page) => page.getByRole('combobox', { name: 'Buscar en Kudos' });
const root = (page) => page.locator('html');

const loginWithoutDailyReward = async (page, request) => {
  await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
    json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
  }));
  await login(page, await registerUser(request));
};

test.describe('en el móvil', () => {
  test.use({ viewport: MOBILE });

  test('la barra inferior lleva a cada sección y marca la activa', async ({ page, request }) => {
    await loginWithoutDailyReward(page, request);
    const nav = page.getByRole('navigation', { name: 'Principal' });
    await expect(nav).toHaveCount(1);
    await expect(nav.getByRole('link', { name: 'Inicio' })).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('button', { name: 'Abrir menú' })).toHaveCount(0);

    await nav.getByRole('link', { name: 'Descubrir' }).click();
    await expect(page).toHaveURL(/\/descubrir$/);
    await expect(nav.getByRole('link', { name: 'Descubrir' })).toHaveAttribute('aria-current', 'page');
    await expect(nav.locator('[aria-current]')).toHaveCount(1);

    // La cola de una categoría sigue siendo Descubrir, aunque no es la página del enlace.
    await page.goto('/series/descubrir');
    await expect(nav.getByRole('link', { name: 'Descubrir' })).toHaveAttribute('aria-current', 'true');

    await nav.getByRole('link', { name: 'Ranking' }).click();
    await expect(page).toHaveURL(/\/ranking$/);
    await expect(nav.getByRole('link', { name: 'Ranking' })).toHaveAttribute('aria-current', 'page');

    await nav.getByRole('link', { name: 'Inicio' }).click();
    await expect(page).toHaveURL(/\/$/);
  });

  test('la barra queda fija abajo y no tapa el final del pie', async ({ page }) => {
    await page.goto('/privacidad');
    // La página se carga bajo demanda: hasta que llega su código, el pie está debajo de «Cargando…».
    await expect(page.getByRole('heading', { level: 1, name: 'Política de privacidad' })).toBeVisible();

    // Se baja y se mide en el mismo paso: al llegar las fuentes, la página cambia de alto y el final se mueve.
    const edges = await page.getByRole('contentinfo').evaluate((footer) => {
      window.scrollTo(0, document.documentElement.scrollHeight);
      const barBox = document.querySelector('[data-bottom-nav]').getBoundingClientRect();
      return { barTop: barBox.top, barBottom: barBox.bottom, footerBottom: footer.getBoundingClientRect().bottom };
    });
    expect(Math.round(edges.barBottom)).toBe(MOBILE.height);
    expect(Math.round(edges.footerBottom)).toBeLessThanOrEqual(Math.round(edges.barTop));
  });

  test('Buscar abre el buscador enfocado y un resultado lleva a su ficha', async ({ page }) => {
    await page.goto('/ranking');
    await bar(page).getByRole('button', { name: 'Buscar' }).click();
    await expect(searchField(page)).toBeFocused();

    await searchField(page).fill(LIST_ITEM.name);
    await page.getByRole('option', { name: new RegExp(LIST_ITEM.name) }).click();
    await expect(page).toHaveURL(`/${LIST_ITEM.category}/item/${LIST_ITEM.id}`);
    await expect(searchField(page)).toBeHidden();

    await bar(page).getByRole('button', { name: 'Buscar' }).click();
    await searchField(page).fill('algo');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/buscar\?q=algo$/);
    await expect(bar(page).getByRole('button', { name: 'Buscar' })).toHaveAttribute('aria-current', 'true');
  });

  test('con sesión, Mi Kudos agrupa las páginas personales y el cierre de sesión', async ({ page, request }) => {
    await loginWithoutDailyReward(page, request);
    const trigger = bar(page).getByRole('button', { name: 'Mi Kudos' });
    const list = page.getByRole('list', { name: 'Mi Kudos' });

    await trigger.click();
    await expect(list.getByRole('link')).toHaveText(['Perfil', 'Wishlist', 'Mis listas', 'Historial de votos', 'Mis propuestas', 'Siguiendo', 'Almas gemelas', 'Conexiones', 'Mensajes', 'Compara tus gustos', 'Importar notas']);
    await list.getByRole('link', { name: 'Historial de votos' }).click();
    await expect(page).toHaveURL(/\/profile\/votes$/);
    await expect(list).toBeHidden();
    await expect(trigger).toHaveAttribute('aria-current', 'true');

    await trigger.click();
    await expect(list.locator('[aria-current="page"]')).toHaveText(['Historial de votos']);
    await list.getByRole('button', { name: 'Cerrar sesión' }).click();
    await expect(userPill(page)).toHaveCount(0);
    await expect(bar(page).getByRole('link', { name: 'Mi Kudos' })).toBeVisible();
  });

  test('sin sesión, Mi Kudos lleva a entrar y después se vuelve a la página', async ({ page, request }) => {
    const user = await registerUser(request);
    await page.goto('/ranking');
    await bar(page).getByRole('link', { name: 'Mi Kudos' }).click();
    await expect(page).toHaveURL(/\/login$/);

    await page.getByLabel('Nombre de usuario').fill(user.username);
    await page.getByLabel('Contraseña', { exact: true }).fill(user.password);
    await page.getByRole('button', { name: 'Iniciar sesión' }).click();
    await page.getByRole('button', { name: 'Saltar' }).click();
    await expect(page).toHaveURL(/\/ranking$/);
    await expect(bar(page).getByRole('button', { name: 'Mi Kudos' })).toBeVisible();
  });

  test('Ctrl+K abre el buscador con un teclado', async ({ page }) => {
    await page.goto('/ranking');
    await expect(searchField(page)).toBeHidden();
    await page.keyboard.press('Control+k');
    await expect(searchField(page)).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(searchField(page)).toBeHidden();
  });
});

test.describe('en escritorio', () => {
  test.use({ viewport: { width: 1280, height: 720 } });

  test('Mi Kudos es el menú de usuario, y la barra de enlaces solo repite «Almas gemelas»', async ({ page, request }) => {
    await loginWithoutDailyReward(page, request);
    await expect(bar(page)).toBeHidden();
    await expect(page.getByRole('navigation', { name: 'Principal' }).getByRole('link')).toHaveText(['Categorías', 'Ranking', 'Almas gemelas']);

    await userMenuButton(page).click();
    const menu = page.getByRole('menu', { name: 'Mi Kudos' });
    await expect(menu.getByRole('menuitem')).toHaveText([
      'Perfil', 'Wishlist', 'Mis listas', 'Historial de votos', 'Mis propuestas', 'Siguiendo', 'Almas gemelas', 'Conexiones', 'Mensajes', 'Compara tus gustos', 'Importar notas', 'Cerrar sesión',
    ]);
    await menu.getByRole('menuitem', { name: 'Wishlist' }).click();
    await expect(page).toHaveURL(/\/wishlist$/);
    await expect(menu).toBeHidden();
  });

  test('un administrador tiene además Administración', async ({ page, request }) => {
    await loginWithoutDailyReward(page, request);
    // El rol se simula en la sesión guardada y en el perfil que la pone al día: solo se prueba qué enlaces salen.
    await page.route(`${API_URL}/api/profile/minimal`, async (route) => {
      const response = await route.fetch();
      const body = await response.json();
      await route.fulfill({ response, json: { ...body, data: { ...body.data, is_admin: true, role: 'admin' } } });
    });
    await page.evaluate(() => {
      const session = JSON.parse(localStorage.getItem('kudos_session'));
      session.state.user.is_admin = true;
      localStorage.setItem('kudos_session', JSON.stringify(session));
    });
    await page.reload();

    await userMenuButton(page).click();
    await expect(page.getByRole('menuitem', { name: 'Administración' })).toBeVisible();
  });

  test('Ctrl+K y ⌘K enfocan el buscador, salvo si se está escribiendo en un campo', async ({ page }) => {
    await page.goto('/ranking');
    await page.keyboard.press('Control+k');
    await expect(searchField(page)).toBeFocused();
    await searchField(page).blur();
    await page.keyboard.press('Meta+k');
    await expect(searchField(page)).toBeFocused();

    await page.goto('/login');
    await page.getByLabel('Nombre de usuario').focus();
    await page.keyboard.press('Control+k');
    await expect(page.getByLabel('Nombre de usuario')).toBeFocused();
  });
});

for (const { title, viewport } of [
  { title: 'en el móvil', viewport: MOBILE },
  { title: 'en escritorio', viewport: { width: 1280, height: 720 } },
]) {
  test.describe(`el tema desde el pie, ${title}`, () => {
    test.use({ viewport });

    test('está con sesión y sin ella, y se elige con el ratón y con las flechas', async ({ page, request }) => {
      await page.goto('/');
      const footer = page.getByRole('contentinfo');
      const palettes = footer.getByRole('radiogroup', { name: 'Cambiar tema' });
      const modes = footer.getByRole('radiogroup', { name: 'Modo' });
      await expect(palettes).toBeVisible();

      await loginWithoutDailyReward(page, request);
      await modes.getByRole('radio', { name: 'Oscuro' }).click();
      await expect(root(page)).toHaveClass(/dark/);
      await palettes.getByRole('radio', { name: 'Azulejo' }).focus();
      await page.keyboard.press('ArrowRight');
      await expect(root(page)).toHaveAttribute('data-palette', 'original');
      await expect(palettes.getByRole('radio', { name: 'Original' })).toBeFocused();

      if (viewport.width >= 1024) {
        const paletteBox = await palettes.boundingBox();
        const modeBox = await modes.boundingBox();
        expect(Math.round(modeBox.y)).toBe(Math.round(paletteBox.y));
        expect(paletteBox.height).toBeLessThan(60);
      }
    });
  });
}
