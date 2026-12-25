import { test, expect, apiSession, login, newUserData, registerUser } from '../support/fixtures.js';
import { ADMIN_USER, LIST_ITEM } from '../support/env.js';

// Los tests van a la vez: cada uno busca su fila por un nombre único y borra lo que crea en el catálogo.
const uniqueName = (label) => `${label} ${newUserData().username}`;
const openSection = (page, name) => page.getByRole('navigation', { name: 'Secciones de administración' }).getByRole('link', { name }).click();
const rowOf = (page, text) => page.getByRole('row').filter({ hasText: text });
const confirm = async (page, name) => {
  await page.getByRole('dialog').getByRole('button', { name, exact: true }).click();
  await expect(page.getByRole('dialog')).toBeHidden();
};
// En las tablas que buscan en la API, espera a la respuesta: sale con retardo y, si coincide con un guardado, la tabla se
// queda con los datos de antes de guardar.
const search = async (page, placeholder, text) => {
  const response = page.waitForResponse((r) => new URL(r.url()).searchParams.get('search') === text);
  await page.getByPlaceholder(placeholder).fill(text);
  await response;
};

test('usuarios: suspender y levantar la suspensión desde la tabla, y cerrar las sesiones desde el detalle', async ({ page }) => {
  const user = await registerUser();
  await apiSession(user);
  await login(page, ADMIN_USER);

  await page.goto('/admin');
  await expect(page).toHaveURL(/\/admin\/users$/);
  await search(page, 'Buscar...', user.username);
  const row = rowOf(page, user.username);
  await row.getByRole('button', { name: 'Suspender', exact: true }).click();
  await page.getByRole('dialog').getByLabel('Motivo').fill('Publicidad.');
  await page.getByRole('dialog').getByLabel('Días de suspensión').fill('3');
  await confirm(page, 'Suspender');
  await expect(row.getByText('SUSPENDIDO')).toBeVisible();
  await row.getByRole('button', { name: 'Levantar la suspensión' }).click();
  await expect(row.getByText('ACTIVO')).toBeVisible();

  await apiSession(user);
  await row.getByRole('link', { name: user.username }).click();
  await expect(page.getByRole('heading', { name: user.username })).toBeVisible();
  const sessions = page.getByText('Sesiones activas').locator('..');
  await expect(sessions).toContainText('1');
  await page.getByRole('button', { name: 'Cerrar sesiones' }).click();
  await expect(page.getByRole('dialog')).toContainText(user.username);
  await confirm(page, 'Revocar sesiones');
  await expect(sessions).toContainText('0');
  await page.getByText('Volver a usuarios').click();
  await expect(page).toHaveURL(/\/admin\/users$/);
});

test('catálogo: crear una categoría, moderar y borrar su ítem, y borrarla', async ({ page }) => {
  const categoryName = uniqueName('Categoría');
  const itemName = uniqueName('Ítem');
  const api = await apiSession(ADMIN_USER);
  await login(page, ADMIN_USER);

  await page.goto('/admin/users');
  await openSection(page, 'Categorías');
  await page.getByRole('button', { name: 'Nueva' }).click();
  await page.getByRole('dialog').getByLabel('Nombre de la categoría').fill(categoryName);
  await page.getByRole('dialog').getByLabel('Descripción').fill('Una categoría de prueba.');
  await confirm(page, 'Crear categoría');
  await page.getByPlaceholder('Buscar categoría...').fill(categoryName);
  const category = rowOf(page, categoryName);
  await category.getByRole('button', { name: 'Editar' }).click();
  await page.getByRole('dialog').getByLabel('Descripción').fill('Otra descripción.');
  await confirm(page, 'Guardar cambios');
  await expect(category).toContainText('Otra descripción.');

  const categories = await api.get('/categories');
  const { id: itemId } = await api.post('/items', {
    name: itemName,
    description: 'Un ítem inventado para probar la moderación.',
    category_id: categories.find(({ name }) => name === categoryName).id,
  });
  await openSection(page, 'Ítems');
  await page.getByRole('combobox', { name: 'Categoría' }).selectOption(categoryName);
  const item = rowOf(page, itemName);
  await item.getByRole('button', { name: 'Moderar' }).click();
  await page.getByRole('dialog').getByLabel('Nuevo estado').selectOption('Inactivo');
  await page.getByRole('dialog').getByLabel(/^Razón/).fill('Está repetido.');
  await confirm(page, 'Moderar');
  await expect(item.getByText('INACTIVO')).toBeVisible();

  // Con ítems, la categoría no se puede borrar: el error del servidor sale dentro del modal.
  await openSection(page, 'Categorías');
  await page.getByPlaceholder('Buscar categoría...').fill(categoryName);
  await category.getByRole('button', { name: 'Eliminar' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Eliminar' }).click();
  await expect(page.getByRole('dialog')).toContainText('tiene 1 ítems asociados, contando los borrados');
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();

  // Un ítem borrado también impide borrar su categoría: se cambia antes a otra. Si la categoría se quedara, otros tests
  // contarían una de más.
  await api.put(`/admin/items/${itemId}`, { category_id: categories.find(({ slug }) => slug === LIST_ITEM.category).id });

  await openSection(page, 'Ítems');
  await search(page, 'Buscar ítem...', itemName);
  await item.getByRole('button', { name: 'Eliminar' }).click();
  await confirm(page, 'Eliminar');
  await expect(item).toHaveCount(0);

  await openSection(page, 'Categorías');
  await page.getByPlaceholder('Buscar categoría...').fill(categoryName);
  await category.getByRole('button', { name: 'Eliminar' }).click();
  await confirm(page, 'Eliminar');
  await expect(category).toHaveCount(0);
});

test('listas editoriales: crear una, añadirle un ítem y borrarla', async ({ page }) => {
  const title = uniqueName('Lista');
  await login(page, ADMIN_USER);

  await page.goto('/admin/lists');
  await page.getByRole('button', { name: 'Nueva' }).click();
  await page.getByRole('dialog').getByLabel('Título').fill(title);
  await confirm(page, 'Crear lista');
  await page.getByPlaceholder('Buscar lista...').fill(title);
  const row = rowOf(page, title);
  await row.getByRole('link', { name: 'Ítems' }).click();

  await page.getByLabel('Buscar ítem para añadir').fill(LIST_ITEM.name);
  await page.getByRole('button', { name: 'Añadir', exact: true }).click();
  await expect(rowOf(page, LIST_ITEM.name).getByRole('button', { name: 'Quitar' })).toBeVisible();

  await page.getByText('Volver a listas').click();
  await page.getByPlaceholder('Buscar lista...').fill(title);
  await row.getByRole('button', { name: 'Eliminar lista' }).click();
  await confirm(page, 'Eliminar');
  await expect(row).toHaveCount(0);
});

test('propuestas y reportes: rechazar una propuesta y eliminar un comentario reportado', async ({ page }) => {
  const proposalName = uniqueName('Propuesta');
  const comment = uniqueName('Comentario');
  const authorApi = await apiSession(await registerUser());
  const categories = await authorApi.get('/categories');
  await authorApi.post('/proposals', {
    name: proposalName,
    description: 'Una propuesta inventada para probar la revisión.',
    // Por slug: la primera de la lista puede ser la que otro test crea y borra a la vez.
    category_id: categories.find(({ slug }) => slug === LIST_ITEM.category).id,
  });
  const { id: commentId } = await authorApi.post(`/items/${LIST_ITEM.id}/comments`, { content: comment });
  const reporterApi = await apiSession(await registerUser());
  await reporterApi.post('/reports', { reportable_type: 'comment', reportable_id: commentId, reason: 'spam' });
  await login(page, ADMIN_USER);

  await page.goto('/admin/proposals');
  await search(page, 'Buscar propuesta...', proposalName);
  const proposal = rowOf(page, proposalName);
  await proposal.getByRole('button', { name: 'Rechazar' }).click();
  await page.getByRole('dialog').getByLabel('Notas de revisión').fill('Ya existe.');
  await confirm(page, 'Rechazar');
  await expect(proposal).toHaveCount(0);
  await page.getByLabel('Estado').selectOption('Rechazadas');
  await expect(proposal.getByText('RECHAZADA')).toBeVisible();

  await openSection(page, 'Reportes');
  await page.getByLabel('Tipo de contenido').selectOption('Comentarios');
  const report = rowOf(page, comment);
  await report.getByRole('button', { name: 'Eliminar' }).click();
  await page.getByRole('dialog').getByLabel(/^Motivo para el autor/).fill('Es publicidad.');
  await confirm(page, 'Eliminar');
  await expect(report).toHaveCount(0);
});
