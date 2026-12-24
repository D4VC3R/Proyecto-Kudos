import { test, expect, content, createVoter, login, openPage } from '../support/fixtures.js';

test('seguir a una persona afín, ver lo que hace y que ella quite a quien la sigue', async ({ page, browser }) => {
  const berto = await createVoter({ is_public: true });
  await berto.api.post('/profile/lists', { title: 'Dramas de Berto', visibility: 'public' });
  const ana = await createVoter();
  await login(page, ana);

  // Sin seguir a nadie, la página propone su perfil.
  await page.goto('/profile');
  await page.getByRole('button', { name: /Abrir Mi Kudos/ }).click();
  await page.getByRole('menuitem', { name: 'Siguiendo' }).click();
  await expect(page).toHaveURL(/\/siguiendo$/);
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
  await expect(page.getByRole('heading', { level: 2, name: 'Aún no hay nada que ver' })).toBeVisible();
  await page.getByRole('region', { name: 'Perfiles con gustos parecidos a los tuyos' })
    .getByRole('link', { name: berto.username, exact: true }).click();
  await expect(page).toHaveURL(`/u/${berto.username}`);

  // Seguir, dejar de seguir y volver a seguir, con el teclado: el foco sigue en el mismo botón.
  const follow = content(page).getByRole('button', { name: `Seguir a ${berto.username}` });
  const unfollow = content(page).getByRole('button', { name: `Dejar de seguir a ${berto.username}` });
  await expect(content(page).getByText('0 seguidores')).toBeVisible();
  await follow.press('Enter');
  await expect(unfollow).toBeFocused();
  await expect(content(page).getByText('1 seguidor', { exact: true })).toBeVisible();
  await unfollow.press('Enter');
  await expect(follow).toBeFocused();
  await expect(content(page).getByText('0 seguidores')).toBeVisible();
  await follow.press('Enter');
  await expect(unfollow).toBeFocused();

  // Sus cinco valoraciones salen juntas, y antes, su lista, que es posterior.
  await page.goto('/siguiendo');
  await expect(content(page).getByRole('heading', { level: 2 })).toHaveText([
    `${berto.username} ha publicado una lista`,
    `${berto.username} ha valorado 5 títulos`,
  ]);
  await expect(content(page).getByRole('link', { name: 'Dramas de Berto' })).toBeVisible();
  await expect(content(page).getByRole('list', { name: `${berto.username} ha valorado 5 títulos` }).getByText('Su nota: 90')).toHaveCount(5);

  // El aviso, uno solo aunque la haya seguido dos veces, lleva a su perfil: allí ve quién la sigue y la quita.
  const bertoPage = await openPage(browser);
  await login(bertoPage, berto);
  await bertoPage.getByRole('button', { name: /^Notificaciones/ }).click();
  const notice = bertoPage.getByText(`${ana.username} ha empezado a seguirte.`);
  await expect(notice).toHaveCount(1);
  await notice.click();
  await expect(bertoPage).toHaveURL(`/u/${berto.username}`);
  await bertoPage.getByRole('button', { name: `Quitar a ${ana.username} de tus seguidores` }).press('Enter');
  await expect(bertoPage.getByText('Todavía no te sigue nadie.')).toBeVisible();
  await expect(content(bertoPage).locator('[tabindex="-1"]').first()).toBeFocused();
  await expect(content(bertoPage).getByText('0 seguidores')).toBeVisible();

  await page.reload();
  await expect(page.getByRole('heading', { level: 2, name: 'Aún no hay nada que ver' })).toBeVisible();
});
