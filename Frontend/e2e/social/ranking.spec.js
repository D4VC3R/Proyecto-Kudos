import { test, expect, expectAccessible, login, nextFrames, registerUser, storeMode } from '../support/fixtures.js';
import { API_URL, MOBILE } from '../support/env.js';

const PER_PAGE = 10;
const PEOPLE = [
  ['mariposa_bnv', 12850], ['wanderlust_7', 11410], ['cinefilo_ana', 10990], ['gwendolyn_m', 10120], ['sara', 5400],
  ...Array.from({ length: 42 }, (_, i) => [`persona_${i + 6}`, 2000 - i * 10]),
];

const FAN = { number: 2, name: 'Aficionado', min_kudos: 500 };
const CRITIC = { number: 4, name: 'Crítico', min_kudos: 10000 };

// El ranking es de todas las cuentas de la base de datos, que cambian con cada test: aquí se responde uno fijo. `myRank`
// es el puesto de quien mira.
const mockRanking = (page, people, myRank = null) => {
  const users = people.map(([name, total], i) => ({
    rank: i + 1, id: `u${i + 1}`, name, username: name, total_kudos: total, avatar: null, level: total >= 10000 ? CRITIC : FAN,
  }));
  const pageOf = (number) => users.slice((number - 1) * PER_PAGE, number * PER_PAGE);

  return page.route(`${API_URL}/api/users/ranking*`, (route) => {
    const current = Number(new URL(route.request().url()).searchParams.get('page') ?? 1);
    return route.fulfill({
      json: {
        data: { top_page: pageOf(current), my_page_data: myRank && pageOf(Math.ceil(myRank / PER_PAGE)) },
        meta: {
          top_pagination: { current_page: current, last_page: Math.ceil(users.length / PER_PAGE), per_page: PER_PAGE, total: users.length },
          my_position: myRank && {
            user_id: users[myRank - 1].id,
            rank: myRank,
            total_kudos: users[myRank - 1].total_kudos,
            kudos_to_next: users[myRank - 2].total_kudos - users[myRank - 1].total_kudos + 1,
          },
        },
      },
    });
  });
};

const band = (page) => page.getByRole('region', { name: 'Quién suma más kudos' });
const places = (page) => band(page).getByRole('listitem');
const place = (page, rank) => places(page).filter({ hasText: new RegExp(`Puesto ${rank}:`) });
const myPosition = (page) => page.getByRole('region', { name: 'Tu posición' });
const nextPage = (page) => page.getByRole('button', { name: 'Siguiente' });

test('el podio pone al primero en el centro y se lee del 1 en adelante', async ({ page }) => {
  await mockRanking(page, PEOPLE);
  await page.goto('/ranking');

  await expect(places(page)).toContainText(Array.from({ length: PER_PAGE }, (_, i) => `Puesto ${i + 1}: ${PEOPLE[i][0]}`));
  await expect(myPosition(page)).toHaveCount(0);
  await expect(place(page, 1)).toContainText('Nivel: Crítico');
  await expect(place(page, 5)).toContainText('Nivel: Aficionado');
  const [first, second, third] = await Promise.all([1, 2, 3].map((rank) => place(page, rank).boundingBox()));
  expect(second.x).toBeLessThan(first.x);
  expect(first.x).toBeLessThan(third.x);
  expect(first.height).toBeGreaterThan(second.height);
  expect(second.height).toBeGreaterThan(third.height);

  await nextPage(page).click();
  await expect(places(page).first()).toContainText('Puesto 11: ');
  await expect(places(page)).toHaveCount(PER_PAGE);
  // Sin podio, y con las barras aún comparadas con el primero.
  const [bar, track] = await place(page, 11).locator('[style*="width"]').evaluate((el) => [el.offsetWidth, el.parentElement.offsetWidth]);
  expect(bar / track).toBeCloseTo(PEOPLE[10][1] / PEOPLE[0][1], 1);
});

test('con dos personas empatadas, solo salen sus dos puestos', async ({ page }) => {
  await mockRanking(page, [['ana', 50], ['berto', 50]]);
  await page.goto('/ranking');

  await expect(places(page)).toContainText(['Puesto 1: ana', 'Puesto 2: berto']);
});

test('la portada enseña el mismo podio, sin la lista', async ({ page }) => {
  await login(page, await registerUser());
  await mockRanking(page, PEOPLE, 47);
  await page.reload();

  await expect(places(page)).toContainText(['Puesto 1: ', 'Puesto 2: ', 'Puesto 3: ']);
  await expect(places(page)).toHaveCount(3);
  await expect(band(page)).toContainText('Vas el 47: te faltan 11 para el 46.');
});

test.describe('en el móvil', () => {
  test.use({ viewport: MOBILE });

  test('la posición propia queda fija abajo sin tapar la barra, el foco ni «Volver arriba»', async ({ page }) => {
    await login(page, await registerUser());
    await mockRanking(page, PEOPLE, 47);
    await page.goto('/ranking');
    await expect(myPosition(page)).toContainText('47Tú · te faltan 11 para el 46');

    const edges = () => page.evaluate(() => {
      const box = (selector) => document.querySelector(selector).getBoundingClientRect();
      return {
        barTop: box('[data-my-position]').top,
        barBottom: box('[data-my-position]').bottom,
        navTop: box('[data-bottom-nav]').top,
        scrollTopBottom: box('button[aria-label="Volver arriba"]').bottom,
        focusBottom: document.activeElement.getBoundingClientRect().bottom,
      };
    });
    const { barTop, barBottom, navTop, scrollTopBottom } = await edges();
    expect(barBottom).toBeLessThanOrEqual(navTop);
    expect(scrollTopBottom).toBeLessThanOrEqual(barTop);

    // Con el teclado, de la lista a la paginación: nada de lo que recibe el foco queda debajo.
    await place(page, 1).getByRole('link').focus();
    for (let i = 2; i <= PER_PAGE + 1; i += 1) {
      await page.keyboard.press('Tab');
      await nextFrames(page);
      const { focusBottom, barTop: top } = await edges();
      expect(focusBottom, `parada ${i}`).toBeLessThanOrEqual(top);
    }

    // En su página ya sale en la lista.
    await page.getByLabel('Ir a la página').fill('5');
    await page.keyboard.press('Enter');
    await expect(place(page, 47)).toContainText('(tú)');
    await expect(myPosition(page)).toHaveCount(0);
  });

  test('un nombre de doce letras se lee entero a 360 px, y a 320 px nada se sale', async ({ page }) => {
    await login(page, await registerUser());
    await mockRanking(page, PEOPLE, 4);
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/ranking');
    await page.evaluate(() => document.fonts.ready);

    for (const rank of [1, 2, 3, 4]) {
      const name = place(page, rank).getByRole('link');
      const { cut, lines } = await name.evaluate((el) => ({
        cut: el.scrollWidth > el.clientWidth || el.scrollHeight > el.clientHeight + 1,
        lines: Math.round(el.offsetHeight / parseFloat(getComputedStyle(el).lineHeight)),
      }));
      expect({ rank, cut, lines }).toEqual({ rank, cut: false, lines: 1 });
    }

    await page.setViewportSize({ width: 320, height: 800 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  });
});

for (const mode of ['light', 'dark']) {
  test(`el ranking pasa axe (${mode})`, async ({ page }) => {
    await login(page, await registerUser());
    await storeMode(page, mode);
    await mockRanking(page, PEOPLE, 47);
    await page.goto('/ranking');
    await expect(myPosition(page)).toBeVisible();
    await expectAccessible(page, '#contenido');
  });
}

for (const [reducedMotion, step, bar] of [['no-preference', 'rise', 'grow'], ['reduce', 'none', 'none']]) {
  test(`el podio y las barras, con prefers-reduced-motion: ${reducedMotion}`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion });
    await mockRanking(page, PEOPLE);
    await page.goto('/ranking');
    await expect(place(page, 1)).toHaveCSS('animation-name', step);
    await expect(place(page, 4).locator('[style*="width"]')).toHaveCSS('animation-name', bar);
  });
}
