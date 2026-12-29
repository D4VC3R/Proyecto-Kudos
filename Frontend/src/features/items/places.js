import { hasText } from '../../lib/text.js';

// Zoom inicial del mapa de un destino: un país se ve entero y una ciudad, de cerca.
const PLACE_MAP_ZOOM = { country: 5, city: 11 };

const toCoordinate = (value) => (typeof value === 'number' || hasText(value) ? Number(value) : Number.NaN);

// Coordenadas { lat, lng } de attributes.coordinates (P625 de Wikidata) si son válidas; si no, null.
export const getPlaceCoordinates = (attributes) => {
  const coordinates = attributes?.coordinates;
  if (!coordinates || typeof coordinates !== 'object' || Array.isArray(coordinates)) return null;
  const lat = toCoordinate(coordinates.lat);
  const lng = toCoordinate(coordinates.lng);
  if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) return null;
  return { lat, lng };
};

/** El destino de un país de producción que nombra un atributo de la ficha, si está en Kudos. */
export const findCountryPlace = (places, attributeKey, name) => (
  attributeKey === 'countries' ? places?.find((place) => place.country === name) : undefined
);

// Un destino sin `kind` se trata como una ciudad.
export const isCountry = (attributes) => attributes?.kind === 'país';

export const getPlaceMapZoom = (attributes) => (isCountry(attributes) ? PLACE_MAP_ZOOM.country : PLACE_MAP_ZOOM.city);
