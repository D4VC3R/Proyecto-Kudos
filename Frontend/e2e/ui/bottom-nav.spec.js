import { test, expect, login, patchJson, registerUser, submitLogin, userMenuButton, userPill } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, MOBILE, itemPath } from '../support/env.js';

// La navegación principal: la barra inferior del móvil, «Mi Kudos», el tema en el pie y Ctrl+K.

const bar = (page) => page.locator('[data-bottom-nav]');
const searchField = (page) => page.getByRole('combobox', { name: 'Buscar en Kudos' });
const root = (page) => page.locator('html');

const TASTE_LINKS = ['Mi ADN', 'Estadísticas', 'Historial de votos', 'Wishlist', 'Mis listas'];
const SOCIAL_LINKS = ['Almas gemelas', 'Conexiones', 'Mensajes', 'Siguiendo', 'Comparar'];

test.describe('en el móvil', () => {
  test.use({ viewport: MOBILE });

  test('la barra inferior lleva a cada sección y marca la activa', async ({ page }) => {
    await login(page, await registerUser());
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

    await nav.getByRole('link', { name: 'Social' }).click();
    await expect(page).toHaveURL(/\/almas-gemelas$/);
    await expect(nav.getByRole('link', { name: 'Social' })).toHaveAttribute('aria-current', 'page');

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
    await expect(page).toHaveURL(itemPath(LIST_ITEM));
    await expect(searchField(page)).toBeHidden();

    await bar(page).getByRole('button', { name: 'Buscar' }).click();
    await searchField(page).fill('algo');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/buscar\?q=algo$/);
    await expect(bar(page).getByRole('button', { name: 'Buscar' })).toHaveAttribute('aria-current', 'true');
  });

  test('con sesión, Mi Kudos agrupa las páginas personales y el cierre de sesión', async ({ page }) => {
    await login(page, await registerUser());
    const trigger = bar(page).getByRole('button', { name: 'Mi Kudos' });
    const group = (name) => bar(page).getByRole('list', { name, exact: true });

    await trigger.click();
    await expect(group('Mis gustos').getByRole('link')).toHaveText(TASTE_LINKS);
    await expect(group('Social').getByRole('link')).toHaveText(SOCIAL_LINKS);
    await expect(group('Cuenta').getByRole('link')).toHaveText(['Perfil', 'Tus kudos', 'Ranking', 'Mis propuestas', 'Importar notas', 'Ajustes', 'Cómo funciona']);
    await group('Mis gustos').getByRole('link', { name: 'Historial de votos' }).click();
    await expect(page).toHaveURL(/\/profile\/votes$/);
    await expect(group('Mis gustos')).toBeHidden();
    await expect(trigger).toHaveAttribute('aria-current', 'true');

    await trigger.click();
    await expect(bar(page).locator('[aria-current="page"]')).toHaveText(['Historial de votos']);
    await bar(page).getByRole('button', { name: 'Cerrar sesión' }).click();
    await expect(userPill(page)).toHaveCount(0);
    await expect(bar(page).getByRole('link', { name: 'Mi Kudos' })).toBeVisible();
  });

  test('sin sesión, Mi Kudos lleva a entrar y después se vuelve a la página', async ({ page }) => {
    const user = await registerUser();
    await page.goto('/ranking');
    await bar(page).getByRole('link', { name: 'Mi Kudos' }).click();
    await expect(page).toHaveURL(/\/login$/);

    await submitLogin(page, user);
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
  test('la cabecera lleva a cada sección y Mi Kudos es el menú de usuario', async ({ page }) => {
    await login(page, await registerUser());
    await expect(bar(page)).toBeHidden();
    await expect(page.getByRole('navigation', { name: 'Principal' }).getByRole('link')).toHaveText(['Inicio', 'Descubrir', 'Ranking', 'Social']);

    await userMenuButton(page).click();
    const menu = page.getByRole('menu', { name: 'Mi Kudos' });
    const group = (name) => menu.getByRole('group', { name, exact: true }).getByRole('menuitem');
    await expect(group('Mis gustos')).toHaveText(TASTE_LINKS);
    await expect(group('Social')).toHaveText(SOCIAL_LINKS);
    await expect(group('Cuenta')).toHaveText(['Perfil', 'Tus kudos', 'Mis propuestas', 'Importar notas', 'Ajustes', 'Cómo funciona']);
    await expect(menu.getByRole('menuitem').last()).toHaveText('Cerrar sesión');
    await menu.getByRole('menuitem', { name: 'Wishlist' }).click();
    await expect(page).toHaveURL(/\/wishlist$/);
    await expect(menu).toBeHidden();
  });

  test('un administrador tiene además Administración', async ({ page }) => {
    await login(page, await registerUser());
    // El rol se simula en la sesión guardada y en el perfil que la pone al día: solo se prueba qué enlaces salen.
    await patchJson(page, `${API_URL}/api/profile/minimal`, (profile) => Object.assign(profile, { is_admin: true, role: 'admin' }));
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

  test('a 768 px, los resultados del buscador se leen dentro de su panel', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 1024 });
    await login(page, await registerUser());
    await page.route(`${API_URL}/api/conversations/unread-count`, (route) => route.fulfill({ json: { data: { unread_count: 12 } } }));
    await patchJson(page, `${API_URL}/api/items?*search=*`, (items) => { items[1].name = 'Un título tan largo que no cabe entero en ningún panel de resultados'; });
    await page.goto('/ranking');
    await expect(page.getByRole('banner').getByRole('link', { name: 'Social (12 sin leer)' })).toBeVisible();

    await searchField(page).fill('Drama');
    const listbox = page.getByRole('listbox', { name: 'Resultados de la búsqueda' });
    const title = (index) => listbox.getByRole('option').nth(index).locator('p').first();
    await expect(title(1)).toHaveText(/^Un título tan largo/);
    const panel = await listbox.boundingBox();
    for (const index of [0, 1]) {
      const box = await title(index).boundingBox();
      expect(box.x + box.width).toBeLessThanOrEqual(panel.x + panel.width);
    }
    // El corto, además, sin recortar.
    expect(await title(0).evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(768);
  });
});

test.describe('Social', () => {
  const tabs = (page) => page.getByRole('navigation', { name: 'Social' });

  test('sin sesión lleva a entrar y después a su primera pestaña', async ({ page }) => {
    const user = await registerUser();
    await page.goto('/');
    await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Social' }).click();
    await expect(page).toHaveURL(/\/login$/);

    await submitLogin(page, user);
    await expect(page).toHaveURL(/\/almas-gemelas$/);
    await expect(tabs(page).getByRole('link')).toHaveText(SOCIAL_LINKS);

    await page.goto('/gente');
    await expect(page).toHaveURL(/\/almas-gemelas$/);
  });

  test('las pestañas cambian de página con el teclado, y la activa se ve a 320 px sin ensanchar la página', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await login(page, await registerUser());
    await page.goto('/almas-gemelas');

    for (const [name, path] of [['Conexiones', '/conexiones'], ['Mensajes', '/mensajes'], ['Siguiendo', '/siguiendo'], ['Comparar', '/profile/compare']]) {
      const tab = tabs(page).getByRole('link', { name });
      await tab.focus();
      await page.keyboard.press('Enter');
      await expect(page).toHaveURL(new RegExp(`${path}$`));
      await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
      await expect(tabs(page).locator('[aria-current="page"]')).toHaveText([name]);
      await expect(bar(page).getByRole('link', { name: 'Social' })).toHaveAttribute('aria-current', 'true');
      await expect(tab).toBeFocused();
    }

    // Al entrar directamente, la pestaña activa, que es la última, también queda a la vista.
    await page.reload();
    await expect(tabs(page).getByRole('link', { name: 'Comparar' })).toBeInViewport({ ratio: 1 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  });
});

for (const { title, viewport } of [
  { title: 'en el móvil', viewport: MOBILE },
  { title: 'en escritorio', viewport: { width: 1280, height: 720 } },
]) {
  test.describe(`el tema desde el pie, ${title}`, () => {
    test.use({ viewport });

    test('está con sesión y sin ella, y se elige con el ratón y con las flechas', async ({ page }) => {
      await page.goto('/');
      const footer = page.getByRole('contentinfo');
      const palettes = footer.getByRole('radiogroup', { name: 'Cambiar tema' });
      const modes = footer.getByRole('radiogroup', { name: 'Modo' });
      await expect(palettes).toBeVisible();

      await login(page, await registerUser());
      await modes.getByRole('radio', { name: 'Oscuro' }).click();
      await expect(root(page)).toHaveClass(/dark/);
      await palettes.getByRole('radio', { name: 'Azulejo' }).focus();
      await page.keyboard.press('ArrowRight');
      await expect(root(page)).toHaveAttribute('data-palette', 'original');
      await expect(palettes.getByRole('radio', { name: 'Original' })).toBeFocused();

      if (viewport.width >= 1024) {
        // En el mismo paso: con la portada aún cargando, el pie puede moverse entre una medida y otra.
        const [paletteBox, modeBox] = await footer.getByRole('radiogroup')
          .evaluateAll((groups) => groups.map((group) => group.getBoundingClientRect().toJSON()));
        expect(Math.round(modeBox.y)).toBe(Math.round(paletteBox.y));
        expect(paletteBox.height).toBeLessThan(60);
      }
    });
  });
}
