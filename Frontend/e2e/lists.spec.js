import { test, expect, apiSession, login, registerUser, submitLogin } from './support/fixtures.js';
import { LIST_ITEM } from './support/env.js';

test('crear una lista y añadirle un ítem desde su ficha', async ({ page, request }) => {
  const title = 'Lista de prueba E2E';
  await login(page, await registerUser(request));

  await page.goto('/mis-listas');
  await page.getByRole('button', { name: 'Nueva lista' }).click();
  const createDialog = page.getByRole('dialog', { name: 'Nueva lista' });
  await createDialog.getByLabel('Título').fill(title);
  await createDialog.getByRole('button', { name: 'Crear lista' }).click();
  await expect(createDialog).toBeHidden();
  await expect(page.getByRole('heading', { name: title })).toBeVisible();

  await page.goto(`/${LIST_ITEM.category}/item/${LIST_ITEM.id}`);
  await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
  await page.getByRole('button', { name: 'Añadir a lista' }).click();

  const addDialog = page.getByRole('dialog', { name: 'Añadir a una lista' });
  await addDialog.getByRole('button', { name: 'Añadir', exact: true }).click();
  await expect(addDialog.getByRole('button', { name: 'En la lista' })).toHaveAttribute('aria-pressed', 'true');

  await page.goto('/mis-listas');
  const card = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: title }) });
  await expect(card).toContainText('1 elemento');
});

test('dar «me gusta» sin sesión lleva a entrar y devuelve a la lista', async ({ page, request }) => {
  const user = await registerUser(request);
  const api = await apiSession(request, user);
  const created = await api.post('/profile/lists', { title: 'Lista pública E2E', visibility: 'public' });
  expect(created.status()).toBe(201);
  const { slug } = (await created.json()).data;

  await page.goto(`/listas/${slug}`);
  await page.getByRole('button', { name: 'Me gusta' }).click();
  await submitLogin(page, user);
  await expect(page).toHaveURL(`/listas/${slug}`);
});
