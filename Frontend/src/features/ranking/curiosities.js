import { formatCount, formatScore } from '../../lib/formatters.js';

// Título y unidad (en singular y en plural) de cada curiosidad del ranking. Los títulos valen para cualquier persona y
// para cualquier categoría: no llevan género.
const TEXTS = {
  most_ratings_this_month: ['Este mes no para', 'nota este mes', 'notas este mes'],
  highest_average: ['Todo le sabe a gloria', 'de media', 'de media'],
  lowest_average: ['Paladar exigente', 'de media', 'de media'],
  most_reviews: ['Siempre con algo que contar', 'reseña', 'reseñas'],
  most_list_likes: ['Sus listas crean escuela', '«me gusta» en sus listas', '«me gusta» en sus listas'],
  most_accepted_proposals: ['Ojo de cazatalentos', 'propuesta aceptada', 'propuestas aceptadas'],
  longest_streak: ['Ni un día sin Kudos', 'día seguido', 'días seguidos'],

  most_votes: ['Aquí opina todo el mundo', 'voto', 'votos'],
  most_votes_today: ['Hoy está que arde', 'voto hoy', 'votos hoy'],
  best_rated_this_month: ['La alegría del mes', 'de media este mes', 'de media este mes'],
  worst_rated_this_month: ['No ha sido su mes', 'de media este mes', 'de media este mes'],
  in_most_lists: ['En todas las quinielas', 'lista', 'listas'],
  most_divisive: ['Amor u odio', 'punto en torno a la media', 'puntos en torno a la media'],
  most_commented: ['Da mucho que hablar', 'comentario', 'comentarios'],
};

const SPECIALIST_TITLES = {
  peliculas: 'Vive en el cine',
  series: 'Un capítulo más y a dormir',
  videojuegos: 'La última partida, de verdad',
  destinos: 'Con la maleta hecha',
};

const isSpecialist = ({ key }) => key === 'most_ratings_in_category';

const getTexts = (curiosity) => {
  if (!isSpecialist(curiosity)) return TEXTS[curiosity.key];
  const { category } = curiosity;
  const name = category.name.toLowerCase();
  return [SPECIALIST_TITLES[category.slug] ?? `Especialista en ${name}`, `nota en ${name}`, `notas en ${name}`];
};

const FIGURES = {
  average: formatScore,
  deviation: (value) => `±${Math.round(value)}`,
};

/**
 * Las curiosidades que se saben contar, con sus textos y en el orden de la API: la primera (`lead`) va destacada y las
 * de quien más vota en cada categoría (`specialists`) van juntas al final.
 *
 * @param {{ key: string, value: number, unit: string, category: ?object }[]} curiosities
 */
export const arrangeCuriosities = (curiosities) => {
  const known = curiosities.flatMap((curiosity) => {
    const texts = getTexts(curiosity);
    if (!texts) return [];
    const [title, one, many] = texts;
    const { value, unit } = curiosity;
    return { ...curiosity, title, figure: (FIGURES[unit] ?? formatCount)(value), caption: value === 1 ? one : many };
  });
  const others = known.filter((curiosity) => !isSpecialist(curiosity));
  const specialists = known.filter(isSpecialist);
  const lead = others.shift() ?? specialists.shift() ?? null;

  return { lead, others, specialists };
};
