import { buildPersonUrl, formatRoles, formatSearchedPerson } from '../../../features/people/people.js';
import { buildItemUrl } from '../../../lib/search.js';

/**
 * Opciones del desplegable a partir de `GET /items?search=`: primero las personas y después los títulos, hasta `limit`
 * en total para que quepa en pantalla. Cada una lleva `person` o `item` para pintar su imagen.
 */
export const buildSearchOptions = ({ data = [], meta }, limit) => [
  // La versión anterior de la API no envía `people`.
  ...(meta?.people ?? []).map((person) => ({
    id: person.id,
    url: buildPersonUrl(person),
    name: person.name,
    detail: formatRoles(person.roles),
    person,
  })),
  ...data.map((item) => ({
    id: item.id,
    url: buildItemUrl(item),
    name: item.name,
    detail: [item.category?.name, item.searched_person && formatSearchedPerson(item.searched_person)].filter(Boolean).join(' · '),
    item,
  })),
].slice(0, limit);
