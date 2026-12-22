export const IMPORT_TEMPLATE_PATH = '/plantilla-notas.csv';
export const IMPORT_SCALES = [5, 10, 100];
export const IMPORT_ROWS_PER_PAGE = 20;

// Con estas valoraciones importadas, el onboarding no pide además la votación rápida.
const MIN_IMPORTED_TO_SKIP_RATING = 5;

const TEMPLATE_STEPS = [
  'Descarga la plantilla y ábrela con una hoja de cálculo.',
  'Escribe el título y la nota de cada uno. El año y la categoría son opcionales, pero ayudan a acertar.',
  'Guárdala como CSV y súbela aquí.',
];

const withoutConnection = (id, name) => ({
  id,
  name,
  intro: `${name} no permite conectar tu cuenta. Sirve cualquier CSV con título y nota.`,
  steps: TEMPLATE_STEPS,
  hasTemplate: true,
});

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
  withoutConnection('filmaffinity', 'Filmaffinity'),
  withoutConnection('metacritic', 'Metacritic'),
  withoutConnection('igdb', 'IGDB'),
  withoutConnection('rawg', 'RAWG'),
  {
    id: 'other',
    name: 'Otro archivo',
    intro: 'Sirve cualquier CSV con título y nota.',
    steps: TEMPLATE_STEPS,
    hasTemplate: true,
  },
];

// El servidor está trabajando: hay que volver a preguntarle.
export const isImportRunning = (voteImport) => ['matching', 'importing'].includes(voteImport?.status);

export const isImportActive = (voteImport) => isImportRunning(voteImport) || voteImport?.status === 'ready';

// Filas hechas y totales de la fase en curso. Las filas pasan de `pending` a su resultado al buscar, y de `found` a
// `imported` o `not_imported` al guardar.
export const getImportProgress = ({ status, counts }) => {
  const [done, left] = status === 'importing'
    ? [counts.imported + counts.not_imported, counts.found]
    : [counts.found + counts.doubtful + counts.not_found + counts.already_rated, counts.pending];
  return { done, total: done + left };
};

export const hasEnoughImported = (imports) =>
  imports.reduce((sum, { counts }) => sum + counts.imported, 0) >= MIN_IMPORTED_TO_SKIP_RATING;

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
