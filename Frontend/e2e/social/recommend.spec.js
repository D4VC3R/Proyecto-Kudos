import { test, expect, actionBar, ARRIVES, connectPeople, createVoter, login, messages } from '../support/fixtures.js';
import { API_URL, DRAMA_ITEMS, LIST_ITEM, itemPath } from '../support/env.js';

// La película que `connectPeople` no valora: el drama sí lo han valorado las dos personas.
const ITEM_PATH = itemPath(LIST_ITEM);

const recommendButton = (page) => page.getByRole('button', { name: 'Recomiéndaselo' });

const messagesUrl = (person) => `${API_URL}/api/conversations/${person.id}/messages`;
// El envío llega a la API, pero se pierde la respuesta.
const loseSendResponse = (page, person) => page.route(messagesUrl(person), async (route) => {
  if (route.request().method() !== 'POST') return route.fallback();
  await route.fetch();
  return route.abort();
});

test('una conexión recibe un título con una frase, lo guarda en su wishlist y lo valora desde el mensaje', async ({ page, browser }) => {
  const { ana, berto, bertoPage } = await connectPeople({ page, browser });
  await bertoPage.goto(`/mensajes/${ana.id}`);
  await expect(messages(bertoPage)).toBeVisible();

  // Al repetir el envío con la misma frase, no llega dos veces.
  await loseSendResponse(page, berto);
  await page.goto(ITEM_PATH);
  await recommendButton(page).press('Enter');
  const dialog = page.getByRole('dialog', { name: `Recomendar «${LIST_ITEM.name}»` });
  await expect(dialog.getByRole('listitem')).toHaveCount(1);
  await expect(dialog.getByText('Ya lo ha valorado')).toHaveCount(0);
  await dialog.getByLabel('Añade una frase (opcional)').fill('Te va a gustar');
  const send = dialog.getByRole('button', { name: `Enviar a ${berto.username}` });
  await send.press('Enter');
  await expect(dialog.getByRole('alert')).toContainText('No se ha podido enviar');
  await page.unroute(messagesUrl(berto));
  await send.press('Enter');
  const sent = dialog.getByRole('button', { name: `Enviado a ${berto.username}` });
  await expect(sent).toBeFocused();
  await expect(dialog.getByRole('status')).toHaveText(`Enviado a ${berto.username}`);
  await page.keyboard.press('Escape');
  await expect(recommendButton(page)).toBeFocused();

  // Llega con la conversación abierta.
  const received = messages(bertoPage).getByRole('listitem').filter({ hasText: 'Te va a gustar' });
  await expect(received).toHaveCount(1, ARRIVES);
  await expect(bertoPage.locator('[aria-live="polite"]').getByText(`Te recomiendo «${LIST_ITEM.name}». Te va a gustar`)).toBeAttached();
  await received.getByRole('button', { name: 'La quiero' }).press('Enter');
  await expect(received.getByRole('button', { pressed: true })).toBeFocused();
  await bertoPage.goto('/wishlist');
  await expect(bertoPage.getByRole('article', { name: LIST_ITEM.name })).toBeVisible();

  await bertoPage.goto(`/mensajes/${ana.id}`);
  await expect(received.getByRole('button', { pressed: true })).toBeVisible();
  await received.getByRole('button', { name: 'Valorar' }).press('Enter');
  const rating = bertoPage.getByRole('dialog', { name: LIST_ITEM.name });
  await rating.getByRole('slider').press('End');
  await rating.getByRole('button', { name: /^Confirmar/ }).press('Enter');
  await expect(received.getByRole('button', { name: 'Tu nota: 100' })).toBeFocused();

  // Quien la envía no puede votar desde su propio mensaje.
  await page.goto(`/mensajes/${berto.id}`);
  const own = messages(page).getByRole('listitem').filter({ hasText: 'Te va a gustar' });
  await expect(own.getByRole('button', { name: 'Valorar' })).toHaveCount(0);

  // La ficha retirada se simula en la respuesta: los títulos de los E2E los comparten todos los tests.
  await bertoPage.route(`${API_URL}/api/conversations/${ana.id}/messages*`, async (route) => {
    const response = await route.fetch();
    const json = await response.json();
    json.data.forEach((message) => { message.item = null; });
    await route.fulfill({ response, json });
  });
  await bertoPage.reload();
  await expect(received).toContainText('El título recomendado ya no está disponible.');
  await expect(received.getByRole('link')).toHaveCount(0);

  await own.getByRole('link', { name: LIST_ITEM.name }).click();
  await expect(page).toHaveURL(new RegExp(`${ITEM_PATH}$`));
});

test('si la recomendación ya había llegado, cambiar la frase y repetir el envío avisa de que llegó con la anterior', async ({ page, browser }) => {
  const { berto } = await connectPeople({ page, browser });
  await loseSendResponse(page, berto);
  await page.goto(ITEM_PATH);
  await recommendButton(page).click();
  const dialog = page.getByRole('dialog');
  const phrase = dialog.getByLabel('Añade una frase (opcional)');
  const send = dialog.getByRole('button', { name: `Enviar a ${berto.username}` });
  await phrase.fill('La primera frase');
  await send.click();
  await expect(dialog.getByRole('alert')).toContainText('No se ha podido enviar');
  await page.unroute(messagesUrl(berto));
  await phrase.fill('Otra frase');
  await send.click();

  const notice = 'Ya le había llegado antes de cambiar la frase.';
  await expect(dialog.getByRole('listitem')).toContainText(notice);
  await expect(dialog.getByRole('status')).toHaveText(`Enviado a ${berto.username}. ${notice}`);
  await page.goto(`/mensajes/${berto.id}`);
  const own = messages(page).getByRole('listitem').filter({ hasText: LIST_ITEM.name });
  await expect(own).toHaveCount(1);
  await expect(own).toContainText('La primera frase');
});

test('un primer envío no avisa de otra frase aunque la API le quite caracteres invisibles', async ({ page, browser }) => {
  const { berto } = await connectPeople({ page, browser });
  await page.goto(ITEM_PATH);
  await recommendButton(page).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Añade una frase (opcional)').fill('Te va a encantar\u200B');
  await dialog.getByRole('button', { name: `Enviar a ${berto.username}` }).click();
  await expect(dialog.getByRole('status')).toHaveText(`Enviado a ${berto.username}`);
});

test('al elegir a quién enviarlo se dice quién lo ha valorado, solo si comparte sus notas', async ({ page, browser }) => {
  const { berto, bertoPage } = await connectPeople({ page, browser });
  await page.goto(itemPath(DRAMA_ITEMS[0]));
  await recommendButton(page).click();
  const person = page.getByRole('dialog').getByRole('listitem').filter({ hasText: berto.username });
  await expect(person).toBeVisible();
  await expect(person).not.toContainText('Ya lo ha valorado');

  await bertoPage.goto('/profile/settings');
  await bertoPage.getByRole('checkbox', { name: 'Mis conexiones pueden ver mis notas' }).check();
  await bertoPage.getByRole('button', { name: 'Guardar cambios' }).click();
  await expect(bertoPage.getByText('Perfil actualizado correctamente')).toBeVisible();

  await page.reload();
  await recommendButton(page).click();
  await expect(person).toContainText('Ya lo ha valorado');
});

test('sin conexiones, la ficha no ofrece recomendarlo', async ({ page }) => {
  const ana = await createVoter();
  await login(page, ana);
  await page.goto(ITEM_PATH);
  await expect(actionBar(page).getByRole('button', { name: 'Añadir a lista' })).toBeVisible();
  await expect(recommendButton(page)).toHaveCount(0);
});
