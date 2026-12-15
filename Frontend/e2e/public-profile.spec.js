import { test, expect, apiSession, registerUser } from './support/fixtures.js';
import { LIST_ITEM } from './support/env.js';

const ITEM_PATH = `/${LIST_ITEM.category}/item/${LIST_ITEM.id}`;

test('desde un comentario se llega al perfil de su autor, solo si es público', async ({ page, request }) => {
  const author = await registerUser(request);
  const api = await apiSession(request, author);
  const commented = await api.post(`/items/${LIST_ITEM.id}/comments`, { content: `Comentario de ${author.name}` });
  expect(commented.status(), await commented.text()).toBe(201);

  // Perfil privado (el valor por defecto): el nombre es texto.
  await page.goto(ITEM_PATH);
  await expect(page.getByText(`Comentario de ${author.name}`)).toBeVisible();
  await expect(page.getByText(author.name, { exact: true })).toBeVisible();
  await expect(page.getByRole('link', { name: author.name })).toHaveCount(0);

  // El nombre de las cuentas de los E2E (minúsculas, cifras y «_») vale también como nombre de usuario.
  const published = await api.put('/profile', { username: author.name, is_public: true });
  expect(published.status(), await published.text()).toBe(200);

  await page.reload();
  await page.getByRole('link', { name: author.name, exact: true }).click();
  await expect(page).toHaveURL(`/u/${author.name}`);
  await expect(page.getByRole('heading', { level: 1, name: author.name })).toBeVisible();
});
