import { test, expect, apiSession, login, registerUser } from '../support/fixtures.js';
import { API_URL, LIST_ITEM } from '../support/env.js';

test('editar una propuesta: la cabecera lo dice y el formulario trae sus datos', async ({ page, request }) => {
  const user = await registerUser(request);
  const { data: categories } = await (await request.get(`${API_URL}/api/categories`)).json();
  const api = await apiSession(request, user);
  const proposed = await api.post('/proposals', {
    name: 'Propuesta para editar E2E',
    description: 'Una propuesta inventada para probar la edición.',
    category_id: categories.find(({ slug }) => slug === LIST_ITEM.category).id,
  });
  expect(proposed.status(), await proposed.text()).toBe(201);
  const { id } = (await proposed.json()).data;
  await login(page, user);

  await page.goto(`/${LIST_ITEM.category}/proposals/${id}/edit`);
  await expect(page.getByRole('heading', { level: 1, name: 'Editar propuesta' })).toBeVisible();
  await expect(page.getByLabel('Título / Nombre')).toHaveValue('Propuesta para editar E2E');
});
