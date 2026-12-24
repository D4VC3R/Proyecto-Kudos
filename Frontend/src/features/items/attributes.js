import { hasText } from '../../lib/text.js';

// Duración en minutos → "2 h 16 min", "45 min" o "2 h" (attribute_schema tipo minutes).
export const formatMinutes = (value) => {
  if (typeof value !== 'number' && !hasText(value)) return null;
  const total = Math.round(Number(value));
  if (!Number.isFinite(total) || total <= 0) return null;
  const hours = Math.floor(total / 60);
  const minutes = total % 60;
  if (hours === 0) return `${minutes} min`;
  if (minutes === 0) return `${hours} h`;
  return `${hours} h ${minutes} min`;
};

// Fecha "YYYY-MM-DD" → formato local español ("14 de marzo de 2024"). Se construye en hora local para que no cambie de día por la zona horaria.
export const formatAttributeDate = (value) => {
  if (!hasText(value)) return null;
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value.trim());
  if (!match) return null;
  const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  if (Number.isNaN(date.getTime())) return null;
  return date.toLocaleDateString('es-ES', { day: 'numeric', month: 'long', year: 'numeric' });
};

// Población con separador de miles en español ("3.305.408"). En es-ES los números de 4 cifras no se agrupan ("1234").
export const formatPopulation = (value) => {
  if (typeof value !== 'number' && !hasText(value)) return null;
  const total = Math.round(Number(value));
  if (!Number.isFinite(total) || total < 0) return null;
  return total.toLocaleString('es-ES');
};

// Cantidad con su unidad ("505.990 km²", "-28 m"), sin salto de línea entre las dos.
const formatQuantity = (value, unit) => (typeof value === 'number' ? `${value.toLocaleString('es-ES')}\u00a0${unit}` : null);

const toText = (value) => {
  if (typeof value === 'number' && Number.isFinite(value)) return String(value);
  return hasText(value) ? value.trim() : null;
};

// Cada tipo devuelve la lista de textos que se pintan como chips. coordinates se pinta como mapa en la ficha (PlaceMap) y url no se pinta todavía.
const VALUE_FORMATTERS = {
  string: (value) => [toText(value)],
  integer: (value) => [toText(value)],
  minutes: (value) => [formatMinutes(value)],
  date: (value) => [formatAttributeDate(value)],
  tags: (value) => (Array.isArray(value) ? value.map(toText) : []),
};

// Atributos con un formato propio por clave, que manda sobre el de su tipo (population es integer, como year, pero lleva separador de miles).
const KEY_FORMATTERS = {
  population: (value) => [formatPopulation(value)],
  area: (value) => [formatQuantity(value, 'km²')],
  elevation: (value) => [formatQuantity(value, 'm')],
};

// Atributos que hay que pintar, en el orden del attribute_schema: [{ key, label, type, values }].
// Se saltan los campos sin valor, con un tipo que no se pinta o, con cardOnly, sin show_in_card.
export const getAttributeEntries = (schema, attributes, { cardOnly = false } = {}) => {
  if (!Array.isArray(schema) || !attributes || typeof attributes !== 'object' || Array.isArray(attributes)) return [];

  return schema.flatMap((field) => {
    if (!field || typeof field !== 'object' || !hasText(field.key)) return [];
    if (cardOnly && !field.show_in_card) return [];

    const format = KEY_FORMATTERS[field.key] ?? VALUE_FORMATTERS[field.type];
    if (!format || !Object.prototype.hasOwnProperty.call(attributes, field.key)) return [];

    const values = format(attributes[field.key]).filter(hasText);
    if (values.length === 0) return [];

    return [{ key: field.key, label: hasText(field.label) ? field.label.trim() : field.key, type: field.type, values }];
  });
};

// Tipos por los que GET /api/items filtra con un valor exacto: los mismos que Category::FILTER_TYPES en el backend, que
// rechaza el resto aunque lleven filterable (el año es un integer).
const FILTER_TYPES = new Set(['tags', 'string']);

// Atributos del attribute_schema por los que se puede filtrar el catálogo, en su orden.
export const getFilterableAttributes = (schema) => {
  if (!Array.isArray(schema)) return [];
  return schema.filter((field) => field && typeof field === 'object' && hasText(field.key) && field.filterable && FILTER_TYPES.has(field.type));
};

// Filtros de la URL de Explorar (`?genres=Drama`) como { clave: valor }. Se ignoran los parámetros que no son atributos
// filtrables (p. ej. los utm_* de un enlace compartido) y los vacíos: la API respondería con un 422.
export const getActiveFilters = (schema, searchParams) => Object.fromEntries(
  getFilterableAttributes(schema)
    .map(({ key }) => [key, searchParams.get(key)?.trim()])
    .filter(([, value]) => hasText(value)),
);

// Opciones del selector de un filtro, con su número de fichas. El valor activo siempre está: la API solo devuelve los
// más frecuentes y, sin su opción, el selector parecería no filtrar.
export const getFilterOptions = (values = [], activeValue) => {
  const options = values.map(({ value, items_count: count }) => ({ value, label: `${value} (${count.toLocaleString('es-ES')})` }));
  if (!activeValue || values.some(({ value }) => value === activeValue)) return options;
  return [{ value: activeValue, label: activeValue }, ...options];
};

// Explorar con un filtro puesto.
export const buildExplorePath = (categorySlug, key, value) => `/${categorySlug}/explore?${new URLSearchParams({ [key]: value })}`;

// La región va en el mismo chip que el país ("Fujian, República Popular China"): en la tarjeta solo caben dos
// valores y, por separado, la región ocuparía el sitio del país. Sin país (o sin región) no cambia nada.
export const joinRegionWithCountry = (entries) => {
  const region = entries.find((entry) => entry.key === 'region');
  const country = entries.find((entry) => entry.key === 'country');
  if (!region || !country) return entries;

  return entries
    .filter((entry) => entry.key !== 'region')
    .map((entry) => (entry.key === 'country'
      ? { ...entry, label: `${region.label}, ${country.label}`, values: [`${region.values[0]}, ${country.values[0]}`] }
      : entry));
};
