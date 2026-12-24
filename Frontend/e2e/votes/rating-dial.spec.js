import { test, expect, login, registerUser } from '../support/fixtures.js';
import { API_URL, VOTE_ITEM } from '../support/env.js';
import { ratingToAngle } from '../../src/features/votes/ratingDial.js';

const dial = (page) => page.getByRole('slider', { name: 'Tu nota' });
const confirmButton = (page) => page.getByRole('button', { name: /^Confirmar/ });
const dialStep = (page) => page.getByRole('heading', { name: '¿Qué te ha parecido?' });

// Punto de la ventana, en mitad del anillo, que corresponde a una nota.
const pointOf = async (page, rating) => {
  const box = await page.locator('[data-dial-ring]').boundingBox();
  const angle = ratingToAngle(rating) * (Math.PI / 180);
  const radius = box.width * 0.4;
  return { x: box.x + box.width / 2 + radius * Math.sin(angle), y: box.y + box.height / 2 - radius * Math.cos(angle) };
};

// Guarda el método y el cuerpo de los votos que envía la página.
const recordVotes = (page) => {
  const votes = [];
  page.on('request', (sent) => {
    if (sent.url().startsWith(`${API_URL}/api/votes`) && sent.method() !== 'GET') votes.push({ method: sent.method(), ...sent.postDataJSON() });
  });
  return votes;
};

const openDial = async (page, request) => {
  await login(page, await registerUser(request));
  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await page.getByRole('button', { name: /^Sí/ }).click();
  await expect(dialStep(page)).toBeVisible();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', 'Sin nota');
  await expect(confirmButton(page)).toBeDisabled();
  // La entrada desplaza el dial: hasta que termina, las posiciones medidas no valen.
  await page.locator('[data-vote-question]').evaluate((el) =>
    Promise.all(el.getAnimations({ subtree: true }).map((animation) => animation.finished)));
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
  { name: 'en un móvil de 360 × 640', use: { viewport: { width: 360, height: 640 }, isMobile: true, hasTouch: true }, pointer: touchPointer },
  { name: 'en escritorio', use: {}, pointer: mousePointer },
];

for (const { name, use, pointer } of DEVICES) {
  test.describe(name, () => {
    test.use(use);

    test('pulsar y arrastrar ponen la nota, y solo se envía al confirmar', async ({ page, request }) => {
      const votes = recordVotes(page);
      await openDial(page, request);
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
      expect(votes).toEqual([expect.objectContaining({ item_id: VOTE_ITEM.id, type: 'vote', rating: 84 })]);
    });
  });
}

test.describe('en un móvil de 360 × 640', () => {
  test.use(DEVICES[0].use);

  test('el paso de la nota cabe entre la cabecera y la barra inferior', async ({ page, request }) => {
    await openDial(page, request);
    const [header, step, nav] = await Promise.all([
      page.locator('[data-site-header]'), page.locator('[data-vote-question]'), page.getByRole('navigation', { name: 'Principal' }),
    ].map((locator) => locator.boundingBox()));
    expect(step.y).toBeGreaterThanOrEqual(header.y + header.height);
    // Con 1 px de margen: el desplazamiento se redondea a píxeles enteros.
    expect(step.y + step.height).toBeLessThanOrEqual(nav.y + 1);
  });
});

test('con el teclado: cifras, flechas y Intro', async ({ page, request }) => {
  const votes = recordVotes(page);
  await openDial(page, request);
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
  expect(votes).toEqual([expect.objectContaining({ type: 'vote', rating: 0 })]);
});

test('con una nota anterior, el dial empieza en ella y la deja cambiar y quitar', async ({ page, request }) => {
  const votes = recordVotes(page);
  // La cola no trae ítems ya votados: se añade el voto a la respuesta hasta que se borra.
  let userVote = { id: 'voto-e2e', type: 'vote', rating: 72 };
  await page.route(`${API_URL}/api/categories/${VOTE_ITEM.category}/next-item`, async (route) => {
    const response = await route.fetch();
    const body = await response.json();
    await route.fulfill({ response, json: { ...body, data: { ...body.data, user_vote: userVote } } });
  });
  await page.route(`${API_URL}/api/votes/voto-e2e`, async (route) => {
    const sent = route.request();
    userVote = sent.method() === 'PUT' ? { ...userVote, ...sent.postDataJSON() } : null;
    await route.fulfill({ json: { data: userVote } });
  });
  await login(page, await registerUser(request));
  await page.goto(`/${VOTE_ITEM.category}/descubrir`);

  await page.getByRole('button', { name: /^Sí/ }).click();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', '72 de 100, Muy bien');
  await dial(page).fill('84');
  await page.getByRole('button', { name: 'Confirmar 84' }).click();
  await expect(page.getByRole('heading', { name: '¡Hecho!' })).toBeVisible();
  // El voto ya existe: un `POST` lo devolvería sin cambiar la nota.
  expect(votes).toEqual([{ method: 'PUT', type: 'vote', rating: 84 }]);

  await page.reload();
  await page.getByRole('button', { name: /^Sí/ }).click();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', '84 de 100, Muy bien');
  await page.getByRole('button', { name: 'Quitar nota' }).click();
  await page.getByRole('button', { name: /^Sí/ }).click();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', 'Sin nota');
  await expect(page.getByRole('button', { name: 'Quitar nota' })).toHaveCount(0);
});
