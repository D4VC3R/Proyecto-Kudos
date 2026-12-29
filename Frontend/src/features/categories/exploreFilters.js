import { formatMinutes, getFilterableAttributes } from '../items/attributes.js';

// Qué órdenes y filtros tiene Explorar, y cómo van en la URL. Todo sale de estas listas y del `attribute_schema` de la
// categoría: un filtro nuevo se añade aquí, sin tocar los componentes.

// `value` es el de la URL; el orden por defecto no va en ella. Los de estreno, solo donde se puede filtrar por año.
const SORTS = [
  { value: '', label: 'Mejor valorados', sort_by: 'vote_avg', sort_order: 'desc' },
  { value: 'popular', label: 'Más populares', sort_by: 'popularity', sort_order: 'desc' },
  { value: 'votes', label: 'Más votados', sort_by: 'votes', sort_order: 'desc' },
  { value: 'newest', label: 'Estreno más reciente', sort_by: 'released', sort_order: 'desc', attribute: 'year' },
  { value: 'oldest', label: 'Estreno más antiguo', sort_by: 'released', sort_order: 'asc', attribute: 'year' },
  { value: 'added', label: 'Recién añadidos', sort_by: 'recent', sort_order: 'desc' },
  { value: 'name', label: 'A–Z', sort_by: 'name', sort_order: 'asc' },
];

// Atributos numéricos que la API filtra por rango, con sus dos parámetros y los límites que admite. No es lo mismo que
// el tipo del esquema: de los demás números la API no sabe filtrar.
const RANGES = {
  year: { params: ['year_from', 'year_to'], min: 1000, max: 9999, format: String },
  runtime: { params: ['runtime_min', 'runtime_max'], min: 1, max: 999, unit: 'minutos', format: formatMinutes },
};

const SCORE = { type: 'score', key: 'min_score', params: ['min_score'], label: 'Nota mínima', steps: [90, 80, 70, 60, 50] };

export const UNRATED = {
  type: 'toggle',
  key: 'unrated',
  params: ['unrated'],
  label: 'Sin valorar',
  description: 'También oculta lo que tienes en tu wishlist y lo que marcaste como «No me interesa».',
};

// No lleva las plataformas en la URL: son privadas, y el enlace se puede compartir.
export const MY_PLATFORMS = { type: 'toggle', key: 'my_platforms', params: ['my_platforms'], label: 'En mis plataformas' };

// Categorías con el filtro «En mis plataformas».
export const VIDEO_CATEGORIES = ['peliculas', 'series'];

export const hasVideoCategory = (slugs) => slugs.some((slug) => VIDEO_CATEGORIES.includes(slug));

// Límites de la API: con más, responde con un 422.
const MAX_VALUES = 20;
const MAX_VALUE_LENGTH = 255;

/** Los órdenes de una categoría. Con texto, el de por defecto es la exactitud: el de la API cuando no se le pide otro. */
export const getSorts = (schema, isSearching = false) => {
  const sorts = SORTS.filter(({ attribute }) => (
    !attribute || schema?.some((field) => field.key === attribute && field.filterable)
  ));
  if (!isSearching) return sorts;

  const [topRated, ...others] = sorts;
  return [{ value: '', label: 'Más parecidos' }, { ...topRated, value: 'rated' }, ...others];
};

/** El orden de la URL; uno desconocido, o que esta categoría no tiene, es el de por defecto. */
export const readSort = (sorts, searchParams) => (
  sorts.find(({ value }) => value === (searchParams.get('sort') ?? '')) ?? sorts[0]
);

/** Los filtros de una categoría que no dependen de la sesión, con los de su esquema delante y en su orden. */
export const getFilters = (schema) => {
  const options = new Set(getFilterableAttributes(schema));

  return [
    ...(schema ?? []).flatMap((field) => {
      if (options.has(field)) return [{ type: 'options', key: field.key, params: [field.key], label: field.label }];
      if (field.filterable && RANGES[field.key]) return [{ type: 'range', key: field.key, label: field.label, ...RANGES[field.key] }];
      return [];
    }),
    SCORE,
  ];
};

const readInteger = (value, min, max) => {
  const number = /^\d+$/.test(value ?? '') ? Number(value) : NaN;
  return number >= min && number <= max ? number : undefined;
};

const READERS = {
  options: ({ key }, searchParams) => {
    const values = searchParams.getAll(key)
      .map((value) => value.trim())
      .filter((value) => value && value.length <= MAX_VALUE_LENGTH && !value.includes('\0'));
    return { [key]: values.length > 0 ? [...new Set(values)].slice(0, MAX_VALUES) : undefined };
  },
  range: ({ params: [fromParam, toParam], min, max }, searchParams) => {
    const from = readInteger(searchParams.get(fromParam), min, max);
    const to = readInteger(searchParams.get(toParam), min, max);
    // Del revés no hay ningún resultado posible: se entiende como el mismo rango.
    return from > to ? { [fromParam]: to, [toParam]: from } : { [fromParam]: from, [toParam]: to };
  },
  score: ({ key }, searchParams) => ({ [key]: readInteger(searchParams.get(key), 0, 100) }),
  toggle: ({ key }, searchParams) => ({ [key]: searchParams.get(key) === '1' ? 1 : undefined }),
};

/**
 * Los valores activos de la URL, por parámetro. Se ignora lo que no es un filtro de la categoría (p. ej. los `utm_*` de
 * un enlace compartido) y lo que la API rechazaría.
 */
export const readActive = (filters, searchParams) => Object.fromEntries(
  filters
    .flatMap((filter) => Object.entries(READERS[filter.type](filter, searchParams)))
    .filter(([, value]) => value !== undefined),
);

/** La URL con unos parámetros cambiados: `undefined` quita el suyo, y una lista lo repite con cada valor. */
export const applyChanges = (searchParams, changes) => {
  const next = new URLSearchParams(searchParams);
  Object.entries(changes).forEach(([param, value]) => {
    next.delete(param);
    [value ?? []].flat().forEach((item) => next.append(param, item));
  });
  return next;
};

/** Los cambios que quitan unos filtros. */
export const clearFilters = (filters) => Object.fromEntries(filters.flatMap(({ params }) => params).map((param) => [param, undefined]));

const formatRange = ({ params, format }, active) => {
  const [from, to] = params.map((param) => active[param] && format(active[param]));
  if (from && to) return from === to ? from : `${from} – ${to}`;
  return from ? `desde ${from}` : `hasta ${to}`;
};

/** Las fichas de los filtros activos, cada una con los cambios que la quitan: una por valor en los que son una lista. */
export const getChips = (filters, active) => filters
  .filter(({ params }) => params.some((param) => param in active))
  .flatMap((filter) => {
    const { type, key, label } = filter;
    if (type === 'options') {
      return active[key].map((value) => ({
        id: `${key}:${value}`,
        key,
        group: label,
        label: value,
        changes: { [key]: active[key].filter((other) => other !== value) },
      }));
    }
    const text = { range: () => `${label}: ${formatRange(filter, active)}`, score: () => `${label}: ${active[key]}`, toggle: () => label }[type]();
    return [{ id: key, key, label: text, changes: clearFilters([filter]) }];
  });

/** Los filtros activos como parámetros de `GET /items`. «En mis plataformas» no está: la API pide cuáles son. */
export const toApiParams = (filters, active) => {
  const params = {};
  filters.forEach((filter) => filter.params.filter((param) => param in active && filter !== MY_PLATFORMS).forEach((param) => {
    if (filter.type === 'options') params.filters = { ...params.filters, [param]: active[param] };
    else params[param] = active[param];
  }));
  return params;
};

/**
 * Opciones de un filtro, con su número de fichas. Los valores activos siempre están: la API solo devuelve los más
 * frecuentes, y sin su casilla parecería que no filtran.
 */
export const getFilterOptions = (values, activeValues = []) => [
  ...activeValues.filter((active) => !values.some(({ value }) => value === active)).map((value) => ({ value })),
  ...values.map(({ value, items_count: count }) => ({ value, count })),
];
