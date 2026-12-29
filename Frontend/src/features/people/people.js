import { hasText } from '../../lib/text.js';
import { formatAttributeDate } from '../items/attributes.js';

// Papeles de una persona, en el orden de las secciones de su página.
export const ROLE_LABELS = { director: 'Dirección', creator: 'Creación', cast: 'Interpretación' };

/** A qué se dedica: «Interpretación · Dirección». */
export const formatRoles = (roles) => roles.map((role) => ROLE_LABELS[role]).join(' · ');

/** Por qué sale un título al buscar a una persona: «Con Robert De Niro», o «De …» si lo dirige o lo ha creado. */
export const formatSearchedPerson = ({ name, role }) => `${role === 'cast' ? 'Con' : 'De'} ${name}`;

export const buildPersonUrl = ({ slug }) => `/persona/${slug}`;

// Papel en `people` de cada atributo de la ficha que lleva nombres de personas.
const ATTRIBUTE_ROLES = { directors: 'director', creators: 'creator' };

/** La persona a la que nombra un atributo de la ficha, si tiene página. */
export const findLinkedPerson = (people, attributeKey, name) => (
  people?.find((person) => person.slug && person.role === ATTRIBUTE_ROLES[attributeKey] && person.name === name)
);

/** Datos de la página de una persona para `ItemFacts`, sin los que faltan. */
export const getPersonFacts = ({ birthday, place_of_birth: placeOfBirth, deathday }) => [
  { key: 'birthday', label: 'Nacimiento', values: [formatAttributeDate(birthday)] },
  { key: 'place_of_birth', label: 'Lugar de nacimiento', values: [placeOfBirth] },
  { key: 'deathday', label: 'Fallecimiento', values: [formatAttributeDate(deathday)] },
].filter(({ values }) => hasText(values[0]));
