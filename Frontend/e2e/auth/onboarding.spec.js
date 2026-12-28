import {
  test, expect, apiSession, expectAccessible, mockImages, patchJson, recordWrites, registerUser, sendLoginForm, skipDailyReward,
  skipOnboardingStep, storeMode, submitLogin, userMenuButton,
} from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

const startOnboarding = async (page) => {
  const user = await registerUser();
  await page.goto('/login');
  await sendLoginForm(page, user);
  await expectStep(page, 1, '¿Qué te interesa?');
  return user;
};

// El paso y su título, que recibe el foco para que se anuncie.
const expectStep = async (page, step, title) => {
  await expect(page.getByText(`Paso ${step} de 5`, { exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { level: 1, name: title })).toBeFocused();
};

const logOut = async (page) => {
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await expect(page.getByText('Sesión cerrada')).toBeVisible();
};

const logInAgain = async (page, user) => {
  await logOut(page);
  await page.goto('/login');
  await sendLoginForm(page, user);
};

const resumeLink = (page) => (
  page.getByRole('region', { name: 'Lo tuyo' }).getByRole('link', { name: 'Sigue con los primeros pasos' })
);

const gettingStarted = (page) => page.getByRole('region', { name: 'Completa tu Kudos' });

const clickButton = (page, name) => page.getByRole('button', { name, exact: true }).click();

test('recorrido completo: plataformas, notas, funciones sociales y resumen, y no vuelve a salir', async ({ page }) => {
  const user = await startOnboarding(page);
  await expect(page.getByRole('group', { name: 'Plataformas que usas' })).toHaveCount(0);
  await clickButton(page, 'Películas');
  await page.getByRole('group', { name: 'Plataformas que usas' }).getByLabel('Netflix').check();
  const updates = recordWrites(page, '/profile');
  await clickButton(page, 'Continuar');
  await expectStep(page, 2, 'Trae tus notas');
  expect(updates).toEqual([['PUT', { interests: ['peliculas'], watch_provider_ids: [8] }]]);
  await clickButton(page, 'Saltar');
  await expectStep(page, 3, 'Valora lo que conozcas');
  await clickButton(page, 'Saltar este paso');

  await expectStep(page, 4, 'Decide qué compartes');
  await expect(page.getByRole('switch')).toHaveCount(4);
  await expect(page.getByRole('switch', { checked: true })).toHaveCount(0);
  const soulmates = page.getByRole('region', { name: 'Almas gemelas', exact: true });
  await expect(soulmates.getByRole('heading', { name: 'Qué verán los demás' })).toBeVisible();
  await soulmates.getByLabel('Fecha de nacimiento').fill('1992-03-04');
  await soulmates.getByRole('button', { name: 'Activar «Almas gemelas»' }).click();
  await expect(soulmates.getByRole('button', { name: 'Desactivar «Almas gemelas»' })).toBeVisible();
  await page.getByRole('switch', { name: 'Hacer público mi perfil' }).click();
  await expect(page.getByRole('switch', { name: 'Hacer público mi perfil' })).toBeChecked();
  await clickButton(page, 'Continuar');

  await expectStep(page, 5, 'Dónde está cada cosa');
  await expect(page.getByRole('region', { name: 'Títulos' }).getByRole('link')).toHaveText(['Descubrir', 'Ranking', 'Películas']);
  const myKudos = page.getByRole('region', { name: 'Mi Kudos' });
  for (const name of ['Mi ADN', 'Mensajes', 'Siguiendo', 'Perfil', 'Tus kudos']) {
    await expect(myKudos.getByRole('link', { name, exact: true })).toBeVisible();
  }
  await expect(myKudos.getByText(/activa «Almas gemelas»/)).toHaveCount(0);
  await clickButton(page, 'Terminar');
  await expect(page).toHaveURL(/\/$/);

  await logInAgain(page, user);
  await expect(userMenuButton(page)).toBeVisible();
  await expect(page).not.toHaveURL(/onboarding/);
});

test('todo saltado: solo guarda que se ha decidido no compartir nada, el resumen enseña todas las temáticas y no vuelve a salir', async ({ page }) => {
  const updates = recordWrites(page, '/profile');
  const user = await startOnboarding(page);
  for (const step of [1, 2, 3, 4]) await skipOnboardingStep(page, step);
  await expectStep(page, 5, 'Dónde está cada cosa');
  await expect(page.getByRole('region', { name: 'Títulos' }).getByRole('link', { name: 'Series' })).toHaveAttribute('href', '/series');
  await expect(page.getByRole('region', { name: 'Mi Kudos' }).getByText(/activa «Almas gemelas»/)).toBeVisible();
  await clickButton(page, 'Terminar');
  await expect(page).toHaveURL(/\/$/);
  expect(updates.filter(([method]) => method === 'PUT')).toEqual([['PUT', { social_settings_decided: true }]]);

  await logInAgain(page, user);
  await expect(userMenuButton(page)).toBeVisible();
  await expect(page).not.toHaveURL(/onboarding/);
});

test('recargar, Atrás y volver a entrar siguen donde se dejó, con lo elegido', async ({ page }) => {
  const user = await startOnboarding(page);
  await clickButton(page, 'Videojuegos');
  await clickButton(page, 'Continuar');
  await expectStep(page, 2, 'Trae tus notas');
  await page.reload();
  await expectStep(page, 2, 'Trae tus notas');

  await page.goBack();
  await expectStep(page, 1, '¿Qué te interesa?');
  await expect(page.getByRole('button', { name: 'Videojuegos' })).toHaveAttribute('aria-pressed', 'true');
  await clickButton(page, 'Continuar');
  await clickButton(page, 'Saltar');
  await expectStep(page, 3, 'Valora lo que conozcas');

  await logInAgain(page, user);
  await expectStep(page, 3, 'Valora lo que conozcas');
});

test('a medias, la portada enlaza a donde se dejó, también en otra pestaña y si falla, y al terminar sale «Completa tu Kudos»', async ({ page, context }) => {
  await startOnboarding(page);
  await clickButton(page, 'Videojuegos');
  await clickButton(page, 'Continuar');
  await expectStep(page, 2, 'Trae tus notas');
  await page.getByRole('banner').getByRole('link', { name: /Kudos/ }).click();
  await expect(page.getByRole('region', { name: 'Para ti' })).toBeVisible();
  await expect(resumeLink(page)).toBeVisible();
  await expect(gettingStarted(page)).toHaveCount(0);

  const otherTab = await context.newPage();
  await skipDailyReward(otherTab);
  const homeUrl = `${API_URL}/api/home`;
  await otherTab.route(homeUrl, (route) => route.fulfill({ status: 500, json: { message: 'Error' } }));
  await otherTab.goto('/');
  await expect(otherTab.getByText('No se ha podido cargar la portada.')).toBeVisible();
  await otherTab.unroute(homeUrl);
  await resumeLink(otherTab).click();
  await expectStep(otherTab, 2, 'Trae tus notas');
  for (const step of [2, 3, 4]) await skipOnboardingStep(otherTab, step);
  await clickButton(otherTab, 'Terminar');
  await expect(gettingStarted(otherTab)).toBeVisible();
  await expect(resumeLink(otherTab)).toHaveCount(0);
});

test('desde una comparación, el enlace a las funciones sociales abre el recorrido completo y al terminar se vuelve a ella', async ({ page }) => {
  const { code } = await (await apiSession(await registerUser())).post('/profile/comparison-link');
  await page.goto(`/comparar/${code}`);
  await page.getByRole('main').getByRole('link', { name: 'Iniciar sesión' }).click();
  await sendLoginForm(page, await registerUser());
  await expect(page.getByText('Paso 1 de 2', { exact: true })).toBeVisible();

  await page.goto('/onboarding?step=social');
  await expectStep(page, 4, 'Decide qué compartes');
  await page.goto('/onboarding');
  await skipOnboardingStep(page, 4);
  await clickButton(page, 'Terminar');
  await expect(page).toHaveURL(new RegExp(`/comparar/${code}$`));
});

test('con el recorrido completo a medias, entrar desde una comparación lleva al corto', async ({ page }) => {
  const { code } = await (await apiSession(await registerUser())).post('/profile/comparison-link');
  const user = await startOnboarding(page);
  await clickButton(page, 'Saltar');
  await expectStep(page, 2, 'Trae tus notas');

  await logOut(page);
  await page.goto(`/comparar/${code}`);
  await page.getByRole('main').getByRole('link', { name: 'Iniciar sesión' }).click();
  await sendLoginForm(page, user);
  await expect(page.getByText('Paso 1 de 2', { exact: true })).toBeVisible();
});

test('quien ya lo hizo no lo ve al entrar después de que otra cuenta cierre sesión en él', async ({ page }) => {
  const finished = await registerUser();
  await page.goto('/login');
  await submitLogin(page, finished);
  await expect(page).toHaveURL(/\/$/);

  await logOut(page);
  await startOnboarding(page);
  await clickButton(page, 'Saltar');
  await expectStep(page, 2, 'Trae tus notas');

  // Entra en el formulario que deja el cierre de sesión, que recuerda la página en la que estaba la otra cuenta.
  await logOut(page);
  await expect(page).toHaveURL(/\/login$/);
  await sendLoginForm(page, finished);
  await expect(page).toHaveURL(/\/$/);
  await expect(page.getByRole('region', { name: 'Lo tuyo' })).toBeVisible();
});

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, cada paso cabe en 320 px y no tiene fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.setViewportSize({ width: 320, height: 640 });
    await startOnboarding(page);
    await clickButton(page, 'Películas');
    await expect(page.getByRole('group', { name: 'Plataformas que usas' })).toBeVisible();

    for (const [step, content] of [
      [1, page.getByRole('group', { name: 'Temáticas' })],
      [2, page.getByRole('link', { name: 'Importar mis notas' })],
      [3, page.getByRole('slider', { name: 'Tu nota' })],
      [4, page.getByRole('switch').first()],
      [5, page.getByRole('region', { name: 'Mi Kudos' })],
    ]) {
      await expect(page.getByText(`Paso ${step} de 5`, { exact: true })).toBeVisible();
      await expect(content).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
      await expectAccessible(page, '#contenido');
      if (step < 5) await skipOnboardingStep(page, step);
    }
  });
}

test('valorar con el dial en el onboarding: confirmar envía la nota y pasa al siguiente, y «No lo conozco» no envía nada', async ({ page }) => {
  const votes = recordWrites(page, '/votes');
  await startOnboarding(page);

  // Los dos únicos videojuegos.
  await page.getByRole('button', { name: 'Videojuegos' }).click();
  await page.getByRole('button', { name: 'Continuar' }).click();
  await clickButton(page, 'Saltar');
  await expect(page.getByText('1 de 2', { exact: true })).toBeVisible();

  const dial = page.getByRole('slider', { name: 'Tu nota' });
  await dial.fill('91');
  expect(votes).toEqual([]);
  await page.getByRole('button', { name: 'Confirmar 91' }).click();

  await expect(page.getByText('2 de 2', { exact: true })).toBeVisible();
  await expect(dial).toBeFocused();
  await expect(dial).toHaveAttribute('aria-valuetext', 'Sin nota');
  await expect(page.getByRole('button', { name: /^Confirmar/ })).toBeDisabled();
  await page.getByRole('button', { name: 'No lo conozco' }).click();

  await expect(dial).toHaveCount(0);
  expect(votes).toEqual([['POST', expect.objectContaining({ type: 'vote', rating: 91 })]]);
});

test('la votación enseña la descripción y más imágenes, y el dial no se mueve aunque el siguiente título no las tenga', async ({ page }) => {
  const cdn = 'https://image.tmdb.org/t/p';
  // Sin la entrada del paso, que mueve el dial mientras dura.
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.setViewportSize({ width: 1366, height: 768 });
  await mockImages(page, cdn, { width: 780, height: 439, isBroken: (path) => path === '1.jpg' });
  await patchJson(page, `${API_URL}/api/onboarding/items?*`, ([first, second]) => {
    Object.assign(first, {
      description: 'Una descripción larga. '.repeat(60),
      gallery: [1, 2, 3, 4, 5].map((image) => ({ thumb: `${cdn}/${image}.jpg`, large: `${cdn}/${image}.jpg` })),
    });
    Object.assign(second, { description: null, gallery: [] });
  });
  await startOnboarding(page);
  await clickButton(page, 'Videojuegos');
  await clickButton(page, 'Continuar');
  await clickButton(page, 'Saltar');

  const stills = page.getByRole('img', { name: /, imagen \d de 3$/ });
  await expect(page.getByText(/Una descripción larga/)).toBeVisible();
  // La que falla deja su sitio a la siguiente.
  await expect(stills).toHaveCount(3);
  await expect(stills.first()).toHaveAttribute('src', `${cdn}/2.jpg`);

  const dial = page.getByRole('slider', { name: 'Tu nota' });
  const skipTitle = page.getByRole('button', { name: 'No lo conozco' });
  await expect(skipTitle).toBeInViewport({ ratio: 1 });
  const position = await dial.boundingBox();
  await skipTitle.click();
  await expect(page.getByText('2 de 2', { exact: true })).toBeVisible();
  await expect(skipTitle).toBeFocused();
  await expect(stills).toHaveCount(0);
  expect(await dial.boundingBox()).toEqual(position);
});
