import { test, expect, login, patchJson, registerUser, sendLoginForm } from '../support/fixtures.js';
import { API_URL, APP_URL } from '../support/env.js';

const NO_COUNTS = {
  total: 0, episodes: 0, invalid: 0, pending: 0, found: 0, doubtful: 0, not_found: 0, already_rated: 0, imported: 0, not_imported: 0,
};

const newImport = (changes = {}) => ({
  id: 'import-e2e',
  source: 'imdb',
  status: 'matching',
  scale: 10,
  max_rating: 9,
  can_change_scale: false,
  new_items: 0,
  max_new_items: 500,
  created_items: 0,
  created_at: '2026-12-22T10:00:00+00:00',
  finished_at: null,
  ...changes,
  counts: { ...NO_COUNTS, ...changes.counts },
});

const candidate = (name, year) => ({ category: 'peliculas', external_id: `${year}`, item_id: null, name, year, thumb: null });
const DOUBTFUL_ROW = {
  row: 4, title: 'Solaris', year: null, category: null, rating: 8.5, status: 'doubtful', item_id: null,
  candidates: [candidate('Solaris', 1972), candidate('Solaris', 2002)],
};

const CSV = { name: 'notas.csv', mimeType: 'text/csv', buffer: Buffer.from('Título;Nota\nAlien;9\n') };
const UNRECOGNIZED = {
  status: 422,
  json: {
    error: {
      code: 'columns_not_recognized',
      message: 'No reconocemos las columnas del archivo.',
      details: { columns: ['Obra', 'Puntos'], sample: [['Alien', '9'], ['Dune', '8'], ['Tron', '7']] },
    },
  },
};

const TMDB_APPROVAL_URL = 'https://www.themoviedb.org/auth/access?request_token=e2e';

// API de importaciones simulada: buscar los títulos llamaría a servicios externos. `api.current` es la importación que
// devuelve la lista, `api.upload` responde a cada subida y a la vuelta de TMDB, y `api.sent` guarda lo que se envía.
const mockImports = async (page, initial = null) => {
  const api = { current: initial, upload: () => ({ status: 201, json: { data: api.current } }), sent: [] };

  await page.route(`${API_URL}/api/imports**`, async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname.replace('/api/imports', '');
    const method = request.method();
    if (method === 'OPTIONS') return route.fallback();
    if (method === 'GET') {
      const data = path.endsWith('/rows') ? [DOUBTFUL_ROW] : [api.current].filter(Boolean);
      return route.fulfill({ json: { data } });
    }

    api.sent.push([method, path, path === '' ? request.postData() : request.postDataJSON()]);
    if (path === '/tmdb') return route.fulfill({ json: { data: { approval_url: TMDB_APPROVAL_URL } } });
    if (path === '' || path === '/tmdb/complete') return route.fulfill(await api.upload());
    if (method === 'DELETE') api.current = { ...api.current, status: 'cancelled' };
    else if (path.endsWith('/confirm')) api.current = { ...api.current, status: 'importing' };
    else if (request.postDataJSON().choices) {
      // La única fila dudosa pasa a encontrada o, con «Ninguna de estas», a no encontrada.
      const [{ candidate: choice }] = request.postDataJSON().choices;
      const { counts } = initial;
      const result = choice === null ? 'not_found' : 'found';
      api.current = { ...api.current, counts: { ...counts, doubtful: 0, [result]: counts[result] + 1 } };
    } else api.current = { ...api.current, ...request.postDataJSON() };
    return route.fulfill({ json: { message: 'Hecho', data: api.current } });
  });

  return api;
};

// La página de TMDB que pide el permiso.
const mockTmdbApproval = (page) => page.route(TMDB_APPROVAL_URL, (route) => route.fulfill({
  contentType: 'text/html', body: `<a href="${APP_URL}/importar/tmdb">Volver a Kudos</a>`,
}));

const goToTmdbAndBack = async (page) => {
  await page.getByRole('button', { name: 'TMDB', exact: true }).click();
  await page.getByRole('button', { name: 'Conectar con TMDB' }).click();
  await expect(page).toHaveURL(TMDB_APPROVAL_URL);
  await page.getByRole('link', { name: 'Volver a Kudos' }).click();
};

const heading = (page, name) => page.getByRole('heading', { level: 2, name });
const fileField = (page) => page.getByLabel('Elige tu archivo o arrástralo aquí');

test('un archivo reconocido se importa con un solo botón, con el teclado y saliendo a mitad de la búsqueda', async ({ page }) => {
  const api = await mockImports(page);
  await login(page, await registerUser());
  await page.goto('/importar');

  await expect(page.getByText('Exporta tus datos')).toBeHidden();
  await page.getByRole('button', { name: 'Letterboxd' }).press('Enter');
  await expect(page.getByRole('listitem').filter({ hasText: 'sin descomprimirlo' })).toBeVisible();
  await expect(page.getByRole('link', { name: /Abrir los ajustes de datos de Letterboxd/ })).toHaveAttribute('href', 'https://letterboxd.com/settings/data/');
  await page.getByRole('button', { name: 'IMDb' }).press('Enter');
  await expect(page.getByText('sin descomprimirlo')).toBeHidden();

  // Con el tabulador se llega al archivo, y Intro abre el selector del sistema.
  await page.keyboard.press('Tab');
  for (let i = 0; i < 10 && !(await fileField(page).evaluate((field) => field === document.activeElement)); i += 1) {
    await page.keyboard.press('Tab');
  }
  api.current = newImport({ counts: { total: 10, pending: 6, found: 4 } });
  const chooser = page.waitForEvent('filechooser');
  await page.keyboard.press('Enter');
  await (await chooser).setFiles(CSV);

  await expect(heading(page, 'Buscando tus títulos')).toBeFocused();
  await expect(page.getByRole('progressbar', { name: 'Buscando tus títulos' })).toHaveAttribute('value', '4');
  await expect(page.getByText('4 de 10')).toBeVisible();

  await page.goto('/ranking');
  await page.goto('/importar');
  await expect(page.getByText('4 de 10')).toBeVisible();

  api.current = newImport({ status: 'ready', counts: { total: 10, found: 7, not_found: 1, already_rated: 2 } });
  await expect(heading(page, 'Esto es lo que hemos encontrado')).toBeVisible();
  await expect(page.getByRole('main').getByRole('status')).toHaveText('Búsqueda terminada');
  await expect(page.getByRole('definition')).toHaveText(['7', '0', '1', '2']);
  await page.getByRole('button', { name: 'Importar 7 encontradas' }).press('Enter');

  await expect(heading(page, 'Guardando tus títulos')).toBeFocused();
  api.current = newImport({ status: 'completed', counts: { total: 10, imported: 7, not_found: 1, already_rated: 2 } });
  await expect(heading(page, '7 títulos importados')).toBeVisible();
  await expect(page.getByRole('main').getByRole('link', { name: 'Compara tus gustos' })).toHaveAttribute('href', '/profile/compare');
  await page.getByRole('link', { name: 'Ver mis votos' }).click();
  await expect(page).toHaveURL(/\/profile\/votes$/);

  // El perfil también lleva a importar; con la importación ya terminada, se empieza de nuevo.
  await page.getByRole('main').getByRole('link', { name: 'Importar notas' }).click();
  await expect(heading(page, '¿Dónde tienes tus notas?')).toBeVisible();
  await expect(page.getByText(/guardó 7 títulos/)).toBeVisible();
});

test('si no se reconocen las columnas, se eligen a mano junto con la escala', async ({ page }) => {
  const api = await mockImports(page);
  await login(page, await registerUser());
  await page.goto('/importar');

  const services = page.getByRole('group', { name: 'Servicios' });
  await expect(services.getByRole('button')).toHaveText(['IMDb', 'Letterboxd', 'TMDB', 'Archivo CSV']);
  await services.getByRole('button', { name: 'Archivo CSV' }).click();
  await expect(page.getByText('Sirve para las notas de cualquier otra web')).toBeVisible();
  const download = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Descargar la plantilla' }).click();
  expect((await download).suggestedFilename()).toBe('plantilla-notas.csv');

  api.upload = () => UNRECOGNIZED;
  await fileField(page).setInputFiles(CSV);
  await expect(heading(page, '¿Qué hay en cada columna?')).toBeFocused();
  await expect(page.getByRole('table', { name: 'Primeras filas del archivo' }).getByRole('row')).toHaveCount(4);

  await page.getByRole('button', { name: 'Buscar mis títulos' }).click();
  await expect(page.getByLabel('Título', { exact: true })).toBeFocused();
  await expect(page.getByText('Elige sobre cuánto están las notas')).toBeVisible();
  await page.getByLabel('Título', { exact: true }).selectOption('Obra');
  await page.getByLabel('Nota', { exact: true }).selectOption('Obra');
  await page.getByLabel('Sobre 100').check();
  await page.getByRole('button', { name: 'Buscar mis títulos' }).click();
  await expect(page.getByText('Elige una columna distinta de la del título')).toBeVisible();
  await page.getByLabel('Nota', { exact: true }).selectOption('Puntos');

  api.sent = [];
  api.upload = () => {
    api.current = newImport({ source: 'generic', can_change_scale: true, counts: { total: 3, pending: 3 } });
    return { status: 201, json: { data: api.current } };
  };
  await page.getByRole('button', { name: 'Buscar mis títulos' }).click();
  await expect(heading(page, 'Buscando tus títulos')).toBeVisible();
  const [[, , form], scale] = api.sent;
  expect(form).toMatch(/name="columns\[title\]"\s+0\s/);
  expect(form).toMatch(/name="columns\[rating\]"\s+1\s/);
  expect(form).not.toContain('columns[year]');
  expect(scale).toEqual(['PATCH', '/import-e2e', { scale: 100 }]);

  // La escala también se corrige en el resumen.
  api.current = { ...api.current, status: 'ready', counts: { ...NO_COUNTS, total: 3, found: 3 } };
  const over10 = page.getByRole('button', { name: 'Sobre 10', exact: true });
  await expect(over10).toHaveAttribute('aria-pressed', 'false');
  await over10.click();
  await expect(over10).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByRole('button', { name: 'Sobre 5', exact: true })).toHaveCount(0);
});

test('revisar las dudosas es opcional: la elegida se suma y se puede cambiar', async ({ page }) => {
  const api = await mockImports(page, newImport({ status: 'ready', counts: { total: 3, found: 2, doubtful: 1 } }));
  await login(page, await registerUser());
  await page.goto('/importar');

  await expect(page.getByRole('button', { name: 'Importar 2 encontradas' })).toBeEnabled();
  const row = page.getByRole('group', { name: 'Solaris' });
  await row.getByRole('button', { name: /1972/ }).press('Enter');
  await expect(page.getByRole('button', { name: 'Importar 3 encontradas' })).toBeVisible();
  await expect(row.getByRole('button', { name: /1972/ })).toBeFocused();
  await expect(row.getByRole('button', { name: /1972/ })).toHaveAttribute('aria-pressed', 'true');

  await row.getByRole('button', { name: 'Ninguna de estas' }).click();
  await expect(row.getByRole('button', { name: 'Ninguna de estas' })).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByRole('button', { name: 'Importar 2 encontradas' })).toBeVisible();
  expect(api.sent.map(([, , body]) => body.choices)).toEqual([[{ row: 4, candidate: 0 }], [{ row: 4, candidate: null }]]);
});

test('si se sale mientras se guardan, «Mis votos» se vuelve a pedir al terminar', async ({ page }) => {
  const api = await mockImports(page, newImport({ status: 'ready', counts: { total: 2, found: 2 } }));
  // Después de entrar: el onboarding sí pregunta por las importaciones.
  await login(page, await registerUser());
  const reads = [];
  page.on('request', (sent) => sent.method() === 'GET' && reads.push(new URL(sent.url()).pathname));
  const countReads = (path) => reads.filter((read) => read === `/api${path}`).length;
  await page.goto('/profile/votes');
  await expect.poll(() => countReads('/votes/my-votes')).toBeGreaterThan(0);
  // Sin una importación en marcha, no se pregunta por ella.
  expect(countReads('/imports')).toBe(0);
  await page.getByRole('main').getByRole('link', { name: 'Importar notas' }).click();
  await page.getByRole('button', { name: 'Importar 2 encontradas' }).click();
  await expect(heading(page, 'Guardando tus títulos')).toBeVisible();

  // Por un enlace de la SPA: con `page.goto` se vaciaría la caché, y la lista se pediría siempre.
  await page.getByRole('button', { name: /Abrir Mi Kudos/ }).click();
  await page.getByRole('menuitem', { name: 'Historial de votos' }).click();
  await expect(page).toHaveURL(/\/profile\/votes$/);
  const readsBefore = countReads('/votes/my-votes');
  api.current = newImport({ status: 'completed', counts: { total: 2, imported: 2 } });
  await expect.poll(() => countReads('/votes/my-votes')).toBeGreaterThan(readsBefore);
});

test('el error de un archivo se lee junto a él, y una importación en curso se puede cancelar', async ({ page }) => {
  const api = await mockImports(page);
  await login(page, await registerUser());
  await page.goto('/importar');
  await page.getByRole('button', { name: 'Archivo CSV' }).click();

  const message = 'El archivo no tiene ninguna nota.';
  api.upload = () => ({ status: 422, json: { error: { code: 'validation_error', message, details: { file: [message] } } } });
  await fileField(page).setInputFiles(CSV);
  await expect(page.getByRole('alert').filter({ hasText: message })).toBeVisible();
  await expect(fileField(page)).toHaveAccessibleDescription(new RegExp(message));

  api.upload = () => {
    api.current = newImport({ counts: { total: 1, pending: 1 } });
    return { status: 201, json: { data: api.current } };
  };
  await fileField(page).setInputFiles(CSV);
  await page.getByRole('button', { name: 'Cancelar importación' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar la importación' }).click();
  await expect(heading(page, '¿Dónde tienes tus notas?')).toBeFocused();
});

test('desde el onboarding, importar vuelve a su paso y con títulos para el ADN no se pide valorar', async ({ page }) => {
  const api = await mockImports(page, newImport({ status: 'ready', counts: { total: 10, found: 10 } }));
  const dna = { missing: 10 };
  await patchJson(page, `${API_URL}/api/profile/dna`, (data) => Object.assign(data, dna));
  await page.goto('/login');
  await sendLoginForm(page, await registerUser());
  await page.getByRole('button', { name: 'Videojuegos' }).click();
  await page.getByRole('button', { name: 'Continuar' }).click();

  // Dejarlo a medias también devuelve a su paso.
  await page.getByRole('link', { name: 'Seguir con la importación' }).click();
  await page.getByRole('link', { name: 'Volver a los primeros pasos' }).click();
  await expect(page.getByText('Paso 2 de 5', { exact: true })).toBeVisible();

  await page.getByRole('link', { name: 'Seguir con la importación' }).click();
  await page.getByRole('button', { name: 'Importar 10 encontradas' }).click();
  await expect(heading(page, 'Guardando tus títulos')).toBeVisible();
  dna.missing = 0;
  api.current = newImport({ status: 'completed', counts: { total: 10, imported: 10 } });
  await expect(heading(page, '10 títulos importados')).toBeVisible();
  await page.getByRole('link', { name: 'Seguir con los primeros pasos' }).click();

  await expect(page.getByText('Ya has importado 10 títulos.')).toBeVisible();
  await page.getByRole('button', { name: 'Continuar' }).click();
  await expect(page.getByText('Paso 4 de 5', { exact: true })).toBeVisible();
});

test('desde el onboarding, cancelar en TMDB devuelve a su paso', async ({ page }) => {
  const api = await mockImports(page);
  await mockTmdbApproval(page);
  await page.goto('/login');
  await sendLoginForm(page, await registerUser());
  await page.getByRole('button', { name: 'Saltar' }).click();
  await page.getByRole('link', { name: 'Importar mis notas' }).click();

  api.upload = () => ({ status: 422, json: { error: { code: 'tmdb_not_approved', message: 'Sin permiso.' } } });
  await goToTmdbAndBack(page);
  await page.getByRole('link', { name: 'Volver a los primeros pasos' }).click();
  await expect(page.getByText('Paso 2 de 5', { exact: true })).toBeVisible();
});

test('las notas de TMDB se importan conectando la cuenta, y un permiso rechazado no importa nada', async ({ page }) => {
  const api = await mockImports(page);
  await mockTmdbApproval(page);
  await login(page, await registerUser());
  await page.goto('/importar');

  const message = 'TMDB no nos ha dado permiso para leer tus notas, así que no hemos importado nada.';
  api.upload = () => ({ status: 422, json: { error: { code: 'tmdb_not_approved', message } } });
  await goToTmdbAndBack(page);
  await expect(page.getByRole('alert').filter({ hasText: message })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Reintentar' })).toBeHidden();
  await page.getByRole('link', { name: 'Volver a importar notas' }).click();

  // TMDB falla al volver: se reintenta sin pedir otro permiso.
  api.upload = () => ({ status: 503, json: { error: { code: 'catalog_unavailable', message: 'TMDB no responde.' } } });
  await goToTmdbAndBack(page);
  await expect(page.getByText('TMDB no responde.')).toBeVisible();
  api.sent = [];
  api.upload = () => {
    api.current = newImport({ source: 'tmdb', max_rating: 10 });
    return { status: 201, json: { data: api.current } };
  };
  await page.getByRole('button', { name: 'Reintentar' }).click();
  await expect(page).toHaveURL(/\/importar$/);
  await expect(page.getByText('Leyendo tus listas de TMDB')).toBeVisible();
  expect(api.sent.map(([, path]) => path)).toEqual(['/tmdb/complete']);

  api.current = newImport({ source: 'tmdb', status: 'ready', counts: { total: 3, found: 3 } });
  await expect(page.getByText('entran en tu wishlist')).toBeVisible();
  await page.getByRole('button', { name: 'Importar 3 encontradas' }).click();
  await expect(heading(page, 'Guardando tus títulos')).toBeVisible();
  api.current = newImport({ source: 'tmdb', status: 'completed', counts: { total: 3, imported: 3 } });
  await expect(heading(page, '3 títulos importados')).toBeVisible();
});
