import { test, expect, apiSession, login, registerUser } from '../support/fixtures.js';
import { LIST_ITEM } from '../support/env.js';

test('editar una propuesta: la cabecera lo dice y el formulario trae sus datos', async ({ page }) => {
  const user = await registerUser();
  const api = await apiSession(user);
  const categories = await api.get('/categories');
  const { id } = await api.post('/proposals', {
    name: 'Propuesta para editar E2E',
    description: 'Una propuesta inventada para probar la edición.',
    category_id: categories.find(({ slug }) => slug === LIST_ITEM.category).id,
  });
  await login(page, user);

  await page.goto(`/${LIST_ITEM.category}/proposals/${id}/edit`);
  await expect(page.getByRole('heading', { level: 1, name: 'Editar propuesta' })).toBeVisible();
  await expect(page.getByLabel('Título / Nombre')).toHaveValue('Propuesta para editar E2E');
  await expect(page.getByLabel('URL de la imagen (opcional)')).toHaveAccessibleDescription(/se mantiene la imagen actual/);
});
