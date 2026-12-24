import { test, expect, apiSession, content, login, registerUser } from '../support/fixtures.js';
import { LIST_ITEM, itemPath } from '../support/env.js';

const ITEM_PATH = itemPath(LIST_ITEM);

// Otra persona, con el perfil público y un comentario en la película. `api` escribe con su sesión.
const createOther = async () => {
  const other = await registerUser();
  const api = await apiSession(other);
  const comment = `Comentario de ${other.username}`;
  await api.put('/profile', { is_public: true });
  await api.post(`/items/${LIST_ITEM.id}/comments`, { content: comment });
  return { ...other, api, comment };
};

const commentCard = (page, text) => page.locator('li').filter({ hasText: text });

test('bloquear desde el perfil con el teclado y desbloquear ahí mismo', async ({ page }) => {
  const other = await createOther();
  await login(page, await registerUser());
  await page.goto(`/u/${other.username}`);
  const profile = page.getByRole('heading', { level: 1, name: other.username, exact: true });
  await expect(profile).toBeVisible();

  await page.getByRole('button', { name: 'Más opciones del perfil' }).focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('menuitem', { name: 'Reportar' })).toBeFocused();
  await page.keyboard.press('ArrowDown');
  await expect(page.getByRole('menuitem', { name: 'Bloquear' })).toBeFocused();
  await page.keyboard.press('Enter');

  const dialog = page.getByRole('dialog', { name: `Bloquear a ${other.username}` });
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('button', { name: 'Más opciones del perfil' })).toBeFocused();

  await page.keyboard.press('Enter');
  await expect(page.getByRole('menuitem', { name: 'Reportar' })).toBeFocused();
  await page.keyboard.press('End');
  await page.keyboard.press('Enter');
  await dialog.getByRole('button', { name: 'Bloquear', exact: true }).press('Enter');

  const blocked = page.getByRole('heading', { level: 1, name: `Has bloqueado a ${other.username}` });
  await expect(blocked).toBeVisible();
  await expect(content(page)).toBeFocused();
  await page.reload();
  await expect(blocked).toBeVisible();

  await page.getByRole('button', { name: 'Desbloquear' }).press('Enter');
  await expect(profile).toBeVisible();
  await expect(content(page)).toBeFocused();
});

test('bloquear desde un comentario, deshacerlo en el aviso y desbloquear desde «Privacidad»', async ({ page }) => {
  const other = await createOther();
  await login(page, await registerUser());
  await page.goto(ITEM_PATH);

  const block = async () => {
    await commentCard(page, other.comment).getByRole('button', { name: 'Más opciones del comentario' }).click();
    await page.getByRole('menuitem', { name: 'Bloquear' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Bloquear', exact: true }).click();
  };
  const notice = page.getByText(`Ya no ves los comentarios de ${other.username}.`);
  const section = page.getByRole('region', { name: /^Comentarios/ });

  await block();
  await expect(notice).toBeVisible();
  await expect(section).toBeFocused();
  await expect(page.getByText(other.comment)).toHaveCount(0);

  await section.getByRole('button', { name: 'Desbloquear' }).click();
  await expect(page.getByText(other.comment)).toBeVisible();
  await expect(notice).toHaveCount(0);
  await expect(section).toBeFocused();

  await block();
  await expect(notice).toBeVisible();
  await page.goto('/profile/privacy');
  await page.getByRole('button', { name: `Desbloquear a ${other.username}` }).click();
  await expect(page.getByText('No has bloqueado a nadie.')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Personas bloqueadas' })).toBeFocused();

  await page.goto(ITEM_PATH);
  await expect(page.getByText(other.comment)).toBeVisible();
});

test('a quien han bloqueado no se le dice: el perfil no existe y su respuesta conserva el hueco', async ({ page }) => {
  const other = await createOther();
  const viewer = await registerUser();
  await login(page, viewer);
  await page.goto(ITEM_PATH);
  await commentCard(page, other.comment).getByRole('button', { name: 'Responder' }).click();
  const reply = `Respuesta de ${viewer.username}`;
  await page.getByLabel('Escribe una respuesta').fill(reply);
  await page.getByRole('button', { name: 'Enviar respuesta' }).click();
  await expect(page.getByText(reply)).toBeVisible();

  await other.api.post(`/profile/blocks/${viewer.id}`);

  await page.reload();
  await expect(page.getByText(reply)).toBeVisible();
  await expect(page.getByText(other.comment)).toHaveCount(0);
  await expect(commentCard(page, reply).getByText('Usuario eliminado', { exact: true })).toBeVisible();
  await expect(commentCard(page, reply).getByRole('button', { name: 'Responder' })).toHaveCount(0);

  await page.goto(`/u/${other.username}`);
  await expect(page.getByRole('heading', { level: 1, name: 'No encontramos este perfil' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Desbloquear' })).toHaveCount(0);
});
