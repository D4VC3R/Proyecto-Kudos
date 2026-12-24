import { test, expect, apiSession, login, registerUser } from '../support/fixtures.js';
import { LIST_ITEM } from '../support/env.js';

test('editar una propuesta: la cabecera lo dice, el formulario trae sus datos y se avisa si falla la imagen', async ({ page }) => {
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
  const image = page.getByLabel('URL de la imagen (opcional)');
  await expect(image).toHaveAccessibleDescription(/se mantiene la imagen actual/);

  // La API rechaza una IP local antes de pedirla: no sale a la red.
  await image.fill('https://127.0.0.1/a.jpg');
  await page.getByRole('button', { name: 'Guardar cambios' }).click();
  await expect(page.getByText('Propuesta actualizada, pero no se ha podido procesar la imagen')).toBeVisible();
});
