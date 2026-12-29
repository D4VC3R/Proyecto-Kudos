import { test, expect, expectAccessible, login, patchJson, recordWrites, registerUser, storeMode } from '../support/fixtures.js';
import { API_URL, FILTER_ITEM, MOBILE, VOTE_ITEM } from '../support/env.js';
import { ratingToAngle } from '../../src/features/votes/ratingDial.js';

const dial = (page) => page.getByRole('slider', { name: 'Tu nota' });
const confirmButton = (page) => page.getByRole('button', { name: /^Confirmar/ });
const dialStep = (page) => page.getByRole('heading', { name: '¿Qué te ha parecido?' });
const interestStep = (page) => page.getByRole('heading', { name: '¿Te interesa?' });
const unknownButton = (page) => page.getByRole('button', { name: /^No lo conozco/ });

// Punto de la ventana, en mitad del anillo, que corresponde a una nota.
const pointOf = async (page, rating) => {
  const box = await page.locator('[data-dial-ring]').boundingBox();
  const angle = ratingToAngle(rating) * (Math.PI / 180);
  const radius = box.width * 0.4;
  return { x: box.x + box.width / 2 + radius * Math.sin(angle), y: box.y + box.height / 2 - radius * Math.cos(angle) };
};

const openDial = async (page) => {
  await login(page, await registerUser());
  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await expect(dialStep(page)).toBeVisible();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', 'Sin nota');
  await expect(confirmButton(page)).toBeDisabled();
};

// El mismo gesto con el ratón y con un dedo: `press`, `move` y `release` reciben una nota del anillo.
const mousePointer = (page) => ({
  press: async (rating) => {
    const { x, y } = await pointOf(page, rating);
    await page.mouse.move(x, y);
    await page.mouse.down();
  },
  move: async (rating) => {
    const { x, y } = await pointOf(page, rating);
    await page.mouse.move(x, y);
  },
  release: () => page.mouse.up(),
});

const touchPointer = async (page) => {
  const cdp = await page.context().newCDPSession(page);
  const send = async (type, rating) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: [await pointOf(page, rating)] });
  return {
    press: (rating) => send('touchStart', rating),
    move: (rating) => send('touchMove', rating),
    release: () => cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }),
  };
};

const DEVICES = [
  { name: 'en un móvil de 360 × 740', use: { viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true }, pointer: touchPointer },
  { name: 'en escritorio', use: {}, pointer: mousePointer },
];

for (const { name, use, pointer } of DEVICES) {
  test.describe(name, () => {
    test.use(use);

    test('pulsar y arrastrar ponen la nota, y solo se envía al confirmar', async ({ page }) => {
      const votes = recordWrites(page, '/votes');
      await openDial(page);
      const { press, move, release } = await pointer(page);
      const scrollY = await page.evaluate(() => window.scrollY);

      await press(25);
      await expect(dial(page)).toHaveAttribute('aria-valuetext', '25 de 100, No me gustó');
      for (const rating of [40, 60, 80, 95]) await move(rating);
      await expect(dial(page)).toHaveAttribute('aria-valuetext', '95 de 100, Me encantó');
      // Al pasar de largo por arriba se queda en el 100, y vuelve con el dedo.
      for (const rating of [100, 2, 15]) await move(rating);
      await expect(dial(page)).toHaveAttribute('aria-valuetext', '100 de 100, Me encantó');
      for (const rating of [2, 98, 84]) await move(rating);
      await release();

      await expect(dial(page)).toHaveAttribute('aria-valuetext', '84 de 100, Muy bien');
      expect(await page.evaluate(() => window.scrollY)).toBe(scrollY);
      await expect(dialStep(page)).toBeVisible();
      expect(votes).toEqual([]);

      await page.getByRole('button', { name: 'Confirmar 84' }).click();
      await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();
      expect(votes).toEqual([['POST', expect.objectContaining({ item_id: VOTE_ITEM.id, type: 'vote', rating: 84 })]]);
    });
  });
}

for (const viewport of [{ width: 360, height: 740 }, MOBILE]) {
  test.describe(`en un móvil de ${viewport.width} × ${viewport.height}`, () => {
    test.use({ viewport, isMobile: true, hasTouch: true });

    test('el dial se ve sin desplazarse y sigue en el mismo sitio con otro título, aunque se llegue desplazado', async ({ page }) => {
      // Sin la entrada de cada paso: mientras se mueve el botón, Playwright desplaza la página para pulsarlo.
      await page.emulateMedia({ reducedMotion: 'reduce' });
      let isFirst = true;
      // El primero, con lo mínimo; el segundo, con textos que podrían empujar el dial.
      await patchJson(page, `${API_URL}/api/categories/${FILTER_ITEM.category}/next-item`, (item) => {
        if (!isFirst) Object.assign(item, { name: 'Un nombre larguísimo '.repeat(8), description: 'Una descripción larga. '.repeat(60) });
      });
      await login(page, await registerUser());
      await page.goto(`/${FILTER_ITEM.category}/descubrir`);
      await expect(page.getByText('Quedan 2 por descubrir')).toBeVisible();
      const ring = page.locator('[data-dial-ring]');
      const [position, header, nav] = await Promise.all([
        ring, page.locator('[data-site-header]'), page.getByRole('navigation', { name: 'Principal' }),
      ].map((locator) => locator.boundingBox()));
      expect(position.y).toBeGreaterThanOrEqual(header.y + header.height);
      expect(position.y + position.height).toBeLessThanOrEqual(nav.y);

      isFirst = false;
      await page.evaluate(() => window.scrollTo(0, 250));
      await unknownButton(page).click();
      await expect(interestStep(page)).toBeVisible();
      expect(await page.evaluate(() => window.scrollY)).toBe(0);
      await page.getByRole('button', { name: 'Volver', exact: true }).click();
      await dial(page).fill('84');
      await page.evaluate(() => window.scrollTo(0, 250));
      await confirmButton(page).click();
      await expect(page.getByRole('heading', { level: 1, name: /^Un nombre larguísimo/ })).toBeVisible();
      await expect(page.getByText('Queda 1 por descubrir')).toBeVisible();
      expect(await ring.boundingBox()).toEqual(position);
    });
  });
}

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, los dos pasos caben en 320 px y no tienen fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.setViewportSize({ width: 320, height: 640 });
    await openDial(page);
    const expectStep = async () => {
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
      await expectAccessible(page, '#contenido');
    };

    await expectStep();
    await unknownButton(page).click();
    await expect(interestStep(page)).toBeVisible();
    await expectStep();
  });
}

test('«No lo conozco» pregunta si interesa, con vuelta atrás, también con el teclado', async ({ page }) => {
  const votes = recordWrites(page, '/votes');
  await openDial(page);

  await unknownButton(page).click();
  await expect(interestStep(page)).toBeFocused();
  await page.getByRole('button', { name: /^Volver Esc/ }).click();
  await expect(dialStep(page)).toBeFocused();

  await page.keyboard.press('n');
  await expect(interestStep(page)).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialStep(page)).toBeFocused();
  expect(votes).toEqual([]);

  await page.keyboard.press('n');
  await page.keyboard.press('1');
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();
  expect(votes).toEqual([['POST', { item_id: VOTE_ITEM.id, type: 'want' }]]);
});

test('con el teclado: cifras, flechas y Intro', async ({ page }) => {
  const votes = recordWrites(page, '/votes');
  await openDial(page);
  const press = async (key, valueText) => {
    await page.keyboard.press(key);
    await expect(dial(page)).toHaveAttribute('aria-valuetext', valueText);
  };

  // Sin nota, Intro no envía nada.
  await press('Enter', 'Sin nota');
  await press('8', '8 de 100, No me gustó');
  await press('4', '84 de 100, Muy bien');
  await expect(dial(page)).toBeFocused();
  await press('ArrowUp', '85 de 100, Muy bien');
  await press('ArrowLeft', '84 de 100, Muy bien');
  await press('PageDown', '74 de 100, Muy bien');
  await press('PageUp', '84 de 100, Muy bien');
  await press('End', '100 de 100, Me encantó');
  await press('Home', '0 de 100, No me gustó');
  expect(votes).toEqual([]);

  // Un 0 es una nota.
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();
  expect(votes).toEqual([['POST', expect.objectContaining({ type: 'vote', rating: 0 })]]);
});

test('con una nota anterior, el dial empieza en ella y la deja cambiar y quitar', async ({ page }) => {
  const votes = recordWrites(page, '/votes');
  // La cola no trae ítems ya votados: se añade el voto a la respuesta hasta que se borra.
  let userVote = { id: 'voto-e2e', type: 'vote', rating: 72 };
  await patchJson(page, `${API_URL}/api/categories/${VOTE_ITEM.category}/next-item`, (item) => Object.assign(item, { user_vote: userVote }));
  await page.route(`${API_URL}/api/votes/voto-e2e`, async (route) => {
    const sent = route.request();
    userVote = sent.method() === 'PUT' ? { ...userVote, ...sent.postDataJSON() } : null;
    await route.fulfill({ json: { data: userVote } });
  });
  await login(page, await registerUser());
  await page.goto(`/${VOTE_ITEM.category}/descubrir`);

  await expect(dial(page)).toHaveAttribute('aria-valuetext', '72 de 100, Muy bien');
  await dial(page).fill('84');
  await page.getByRole('button', { name: 'Confirmar 84' }).click();
  await expect(page.getByRole('heading', { name: '¡Hecho!' })).toBeVisible();
  // El voto ya existe: un `POST` lo devolvería sin cambiar la nota.
  expect(votes).toEqual([['PUT', { type: 'vote', rating: 84 }]]);

  await page.reload();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', '84 de 100, Muy bien');
  await page.getByRole('button', { name: 'Quitar nota' }).click();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', 'Sin nota');
  await expect(page.getByRole('button', { name: 'Quitar nota' })).toHaveCount(0);
  await expect(dialStep(page)).toBeFocused();
});
