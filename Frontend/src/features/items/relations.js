// Los títulos conciertan con la categoría de la ficha: «Ambientada en» en una película y «Ambientado en» en un videojuego.
const MASCULINE_CATEGORIES = ['videojuegos', 'destinos'];

/**
 * Las filas que cierran la ficha, en orden y sin las vacías: las relaciones y, al final, los similares.
 *
 * @param {object} data
 * @param {string} [data.categorySlug] La categoría de la ficha.
 * @param {Record<string, object[]>} [data.relations] Los grupos de `GET /items/{id}/relations`.
 * @param {object[]} [data.similarItems]
 * @returns {{ id: string, title: string, items: object[] }[]}
 */
export const getRelatedRows = ({ categorySlug, relations = {}, similarItems = [] }) => {
  const ending = MASCULINE_CATEGORIES.includes(categorySlug) ? 'o' : 'a';

  return [
    { id: 'items-set-in', title: `Ambientad${ending} en`, items: relations.set_in },
    { id: 'items-based-on', title: `Basad${ending} en`, items: relations.based_on },
    { id: 'items-inspired-by', title: `Inspirad${ending} en`, items: relations.inspired_by },
    { id: 'items-adaptations', title: 'Adaptaciones', items: relations.adaptations },
    { id: 'items-saga', title: 'De la misma saga', items: relations.saga },
    { id: 'items-set-here', title: 'Ambientadas aquí', items: relations.set_here },
    { id: 'similar-items', title: 'Similares', items: similarItems },
  ].filter(({ items }) => items?.length > 0);
};
