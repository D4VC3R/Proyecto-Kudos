import { test, expect, apiSession, content, expectAccessible, holdResponse, login, registerUser, submitLogin, userMenuButton } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, itemPath } from '../support/env.js';

test('crear una lista y añadirle un ítem desde su ficha', async ({ page }) => {
  const title = 'Lista de prueba E2E';
  await login(page, await registerUser());

  await page.goto('/mis-listas');
  await page.getByRole('button', { name: 'Nueva lista' }).click();
  const createDialog = page.getByRole('dialog', { name: 'Nueva lista' });
  await createDialog.getByLabel('Título').fill(title);
  await createDialog.getByRole('button', { name: 'Crear lista' }).click();
  await expect(createDialog).toBeHidden();
  await expect(page.getByRole('heading', { name: title })).toBeVisible();

  await page.goto(itemPath(LIST_ITEM));
  await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
  await page.getByRole('button', { name: 'Añadir a lista' }).click();

  const addDialog = page.getByRole('dialog', { name: 'Añadir a una lista' });
  await addDialog.getByRole('button', { name: 'Añadir', exact: true }).click();
  await expect(addDialog.getByRole('button', { name: 'En la lista' })).toHaveAttribute('aria-pressed', 'true');

  await page.goto('/mis-listas');
  const card = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: title }) });
  await expect(card).toContainText('1 elemento');
});

test('un doble clic en «Crear lista» la envía una vez, Escape no cierra mientras tanto y tras un error se puede reintentar', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto('/mis-listas');

  // Lo que se envíe antes de `release` se retiene y falla; lo de después llega a la API.
  let posts = 0;
  let release;
  const held = new Promise((resolve) => { release = resolve; });
  const failHeld = async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    posts += 1;
    await held;
    return route.fulfill({ status: 500, json: { message: 'Fallo de prueba' } });
  };
  await page.route(`${API_URL}/api/profile/lists`, failHeld);

  await page.getByRole('button', { name: 'Nueva lista' }).click();
  const dialog = page.getByRole('dialog', { name: 'Nueva lista' });
  await dialog.getByLabel('Título').fill('Lista con doble clic E2E');
  const create = dialog.getByRole('button', { name: 'Crear lista' });
  await create.dblclick();
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveAttribute('aria-busy', 'true');
  release();

  await expect(dialog.getByRole('alert')).toHaveText('Fallo de prueba');
  expect(posts).toBe(1);

  await page.unroute(`${API_URL}/api/profile/lists`, failHeld);
  await create.click();
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('heading', { name: 'Lista con doble clic E2E' })).toHaveCount(1);
});

test('dar «me gusta» sin sesión lleva a entrar y devuelve a la lista', async ({ page }) => {
  const user = await registerUser();
  const api = await apiSession(user);
  const { slug } = await api.post('/profile/lists', { title: 'Lista pública E2E', visibility: 'public' });

  await page.goto(`/listas/${slug}`);
  await page.getByRole('button', { name: 'Me gusta' }).click();
  await submitLogin(page, user);
  await expect(page).toHaveURL(`/listas/${slug}`);
});

test('«Me gustan» se actualiza al dar «me gusta» en una lista, y desde ahí se quita', async ({ page }) => {
  const author = await registerUser();
  const api = await apiSession(author);
  await api.put('/profile', { is_public: true });
  const title = 'Lista para guardar E2E';
  const { slug } = await api.post('/profile/lists', { title, visibility: 'public' });
  await login(page, await registerUser());

  await page.goto(`/listas/${slug}`);
  await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Mis listas' }).click();
  await expect(page.getByRole('button', { name: 'Nueva lista' })).toBeVisible();
  const tab = page.getByRole('navigation', { name: 'Mis listas' }).getByRole('link', { name: 'Me gustan' });
  await tab.click();
  await expect(page).toHaveURL(/\/mis-listas\/me-gustan$/);
  await expect(tab).toBeFocused();
  await expect(tab).toHaveAttribute('aria-current', 'page');
  const empty = page.getByRole('heading', { name: 'Todavía no te gusta ninguna lista' });
  await expect(empty).toBeVisible();
  await expect(page.getByRole('button', { name: 'Nueva lista' })).toHaveCount(0);

  // Con el historial, sin recargar: lo que ya estaba en la caché tiene que ponerse al día.
  await page.goBack();
  await page.goBack();
  await page.getByRole('button', { name: 'Me gusta', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Quitar me gusta' })).toBeVisible();
  await page.goForward();
  await page.goForward();
  const card = content(page).getByRole('listitem').filter({ has: page.getByRole('heading', { name: title }) });
  await expect(card.getByRole('link', { name: `@${author.username}` })).toBeVisible();
  await expectAccessible(page, '#contenido');

  await card.getByRole('link', { name: title }).click();
  await expect(page).toHaveURL(`/listas/${slug}`);
  await page.goBack();
  await card.getByRole('button', { name: `Quitar me gusta de «${title}»` }).press('Enter');
  await expect(empty).toBeVisible();
  await expect(content(page).locator('[tabindex="-1"]').first()).toBeFocused();
});

test('«Me gustan» en una página que no existe pasa a la última, sin quedarse en blanco', async ({ page }) => {
  const title = 'Lista ajena E2E';
  const { id } = await (await apiSession(await registerUser())).post('/profile/lists', { title, visibility: 'public' });
  const viewer = await registerUser();
  await (await apiSession(viewer)).post(`/lists/${id}/like`);
  await login(page, viewer);

  const releaseLastPage = await holdResponse(page, /\/profile\/lists\/liked\?page=1$/);
  await page.goto('/mis-listas/me-gustan?page=9');
  await expect(page).toHaveURL(/\/mis-listas\/me-gustan$/);
  await expect(content(page).getByText('Cargando...')).toBeVisible();
  releaseLastPage();
  await expect(content(page).getByRole('heading', { name: title })).toBeVisible();
});
