export const IMPORT_TEMPLATE_PATH = '/plantilla-notas.csv';
export const IMPORT_SCALES = [5, 10, 100];
export const IMPORT_ROWS_PER_PAGE = 20;
// El máximo de la API: la lista completa puede tener miles.
export const IMPORT_LIST_ROWS_PER_PAGE = 50;

// De dónde se importa: cada servicio enseña solo sus pasos.
export const IMPORT_SERVICES = [
  {
    id: 'imdb',
    name: 'IMDb',
    steps: [
      'Abre tus valoraciones en IMDb con la sesión iniciada.',
      'Pulsa «Export», arriba a la derecha, y descarga el archivo CSV.',
      'Súbelo aquí tal cual.',
    ],
    link: { href: 'https://www.imdb.com/list/ratings', text: 'Abrir tus valoraciones en IMDb' },
  },
  {
    id: 'letterboxd',
    name: 'Letterboxd',
    steps: [
      'Abre los ajustes de datos de Letterboxd con la sesión iniciada.',
      'Exporta tus datos y descarga el archivo ZIP.',
      'Súbelo aquí tal cual, sin descomprimirlo.',
    ],
    link: { href: 'https://letterboxd.com/settings/data/', text: 'Abrir los ajustes de datos de Letterboxd' },
  },
  {
    id: 'tmdb',
    name: 'TMDB',
    intro: 'Leemos tus notas y tu lista de pendientes una sola vez y después retiramos el permiso.',
    steps: [
      'Pulsa «Conectar con TMDB» e inicia sesión allí si te lo pide.',
      'Da permiso a Kudos: TMDB te traerá de vuelta.',
    ],
    canConnect: true,
  },
  {
    id: 'csv',
    name: 'Archivo CSV',
    intro: 'Sirve para las notas de cualquier otra web, como Filmaffinity o IGDB: basta un CSV con título y nota.',
    steps: [
      'Descarga la plantilla y ábrela con una hoja de cálculo.',
      'Escribe el título y la nota de cada uno. El año y la categoría son opcionales, pero ayudan a acertar.',
      'Guárdala como CSV y súbela aquí.',
    ],
    hasTemplate: true,
  },
];

// El servidor está trabajando: hay que volver a preguntarle.
export const isImportRunning = (voteImport) => ['matching', 'importing'].includes(voteImport?.status);

export const isImportActive = (voteImport) => isImportRunning(voteImport) || voteImport?.status === 'ready';

// Lo que se puede consultar antes de confirmar. Las dudosas van aparte, porque hay que elegir.
const IMPORT_GROUPS = [
  { id: 'found', label: 'Para importar', statuses: ['found', 'discarded'] },
  {
    id: 'already_rated',
    label: 'Ya las tenías',
    statuses: ['already_rated'],
    reason: 'No se importan porque ya las tienes en Kudos, votadas o en tu wishlist.',
  },
  {
    id: 'not_found',
    label: 'No están',
    statuses: ['not_found'],
    reason: 'No se importan porque no hemos encontrado a qué título corresponden.',
  },
];

export const getImportGroups = (counts) => IMPORT_GROUPS
  .map((group) => ({ ...group, count: group.statuses.reduce((total, status) => total + counts[status], 0) }))
  .filter(({ count }) => count > 0);

// Filas hechas y totales de la fase en curso. Las filas pasan de `pending` a su resultado al buscar, y de `found` a
// `imported` o `not_imported` al guardar.
export const getImportProgress = ({ status, counts }) => {
  const [done, left] = status === 'importing'
    ? [counts.imported + counts.not_imported, counts.found]
    : [counts.found + counts.doubtful + counts.not_found + counts.already_rated, counts.pending];
  return { done, total: done + left };
};

// Las páginas pueden repetir filas (ver getNextDoubtfulPage).
export const getUniqueRows = (pages) => [
  ...new Map(pages.flatMap((page) => page.data).map((row) => [row.row, row])).values(),
];

// Una fila ya elegida lleva `choice` (el índice de la candidata o null) y sigue a la vista para poder cambiarla.
export const countUnresolved = (rows) => rows.filter((row) => row.choice === undefined).length;

// La API solo pagina las que siguen dudosas: cada elección adelanta las siguientes, y pedir la página que toca por
// orden se saltaría algunas.
export const getNextDoubtfulPage = (pages) =>
  Math.floor(countUnresolved(getUniqueRows(pages)) / IMPORT_ROWS_PER_PAGE) + 1;
