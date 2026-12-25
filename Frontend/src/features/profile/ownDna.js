// En el orden en el que se pintan. La API manda solo las claves de cada categoría.
const FAVORITE_TITLES = {
  genres: 'Géneros favoritos',
  directors: 'Dirección favorita',
  creators: 'Creadores favoritos',
  cast: 'Reparto favorito',
  platforms: 'Plataformas favoritas',
  studios: 'Estudios favoritos',
  countries: 'Países favoritos',
  regions: 'Regiones favoritas',
};

/** Los favoritos de una categoría que tienen algo que enseñar: `[{ key, title, groups }]`. */
export const getFavoriteSections = (favorites) => Object.entries(FAVORITE_TITLES)
  .map(([key, title]) => ({ key, title, groups: favorites[key] ?? [] }))
  .filter(({ groups }) => groups.length > 0);

/** `popularity.verdict` del ADN, dicho a su dueño. */
export const POPULARITY_TITLES = {
  mainstream: 'Lo tuyo es lo popular',
  balanced: 'Mezclas lo popular y lo minoritario',
  niche: 'Lo tuyo es lo minoritario',
};

// Sin la frase: está escrita para su dueño.
export const getArchetypeText = ({ name }) => `Mi arquetipo en Kudos es «${name}». ¿Cuál es el tuyo?`;
