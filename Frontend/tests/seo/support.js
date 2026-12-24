import { createMetaHandler } from '../../api/_lib/seo.js';

export const ORIGIN = 'https://kudos.example.test';
export const ENV = {
  VITE_API_URL: 'https://api.example.test/api',
  VITE_STORAGE_URL: 'https://api.example.test/storage/',
};
// Como el `app.html` compilado, que ya trae su propia `description`.
export const TEMPLATE = `<!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/svg+xml" href="/assets/favicon-CYvQuHf9.svg" />
    <link rel="alternate icon" href="/assets/favicon-BuU_IiDV.ico" />
    <meta name="description" content="Descripción de la plantilla" />
    <title>Kudos</title>
    <script type="module" crossorigin src="/assets/index-test.js"></script>
    <link rel="modulepreload" crossorigin href="/assets/vendor-react-test.js">
    <link rel="stylesheet" crossorigin href="/assets/index-test.css">
  </head>
  <body>
    <div id="root"></div>
  </body>
</html>
`;

export const makeReq = (url, headers = {}) => (
  { url, headers: { host: 'kudos.example.test', 'x-forwarded-proto': 'https', ...headers } }
);

export const makeRes = () => ({
  statusCode: 200,
  headers: {},
  setHeader(key, value) { this.headers[key.toLowerCase()] = value; },
  end(body) { this.body = body; },
});

/** Respuesta de la API falsa: `{ status, data }`, `'throw'` para un fallo de red o nada para un 404. */
function apiResponse(entry = { status: 404 }) {
  if (entry === 'throw') throw new Error('api unavailable');
  return new Response(JSON.stringify({ data: entry.data }), { status: entry.status ?? 200 });
}

/**
 * `fetch` falso que anota las llamadas. `routes` da la respuesta de cada ruta de la API, sin la query (`/items/…`); con
 * `template: null` falla la plantilla.
 */
export function mockFetch(routes = {}, { template = TEMPLATE } = {}) {
  const calls = [];
  const fetchImpl = async (url, options) => {
    calls.push({ url, options });
    if (!url.endsWith('/index.html')) return apiResponse(routes[url.slice(ENV.VITE_API_URL.length).split('?')[0]]);
    if (template === null) throw new Error('template unavailable');
    return new Response(template);
  };
  const isTemplate = (call) => call.url.endsWith('/index.html');
  return Object.assign(fetchImpl, {
    templateCalls: () => calls.filter(isTemplate),
    apiCalls: () => calls.filter((call) => !isTemplate(call)),
  });
}

/** Respuesta de la función de metadatos a un rastreador que pide `url`. */
export async function runMeta(fetchImpl, url, { env = ENV, headers } = {}) {
  const res = makeRes();
  await createMetaHandler({ fetchImpl, env })(makeReq(url, headers), res);
  return res;
}
