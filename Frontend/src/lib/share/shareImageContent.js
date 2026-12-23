import { formatTitles } from '../text.js';
import { formatDecade, getVerdictText } from './culturalDna.js';

/*
 * Qué dicen las imágenes para compartir. Las usan el navegador (`src/`) y las funciones de Vercel (`api/`), que además
 * calculan con ellas la versión de la URL. Nunca llevan notas, carátulas ni avatares.
 *
 * @typedef {object} ShareImageContent
 * @property {string|null} eyebrow Línea encima del título.
 * @property {string} title
 * @property {string|null} stamp Texto del sello.
 * @property {{title: string, items: {label: string, percentage: number}[]}|null} bars
 * @property {{label: string, value: string}[]} facts
 */

const MAX_BARS = 5;
const MAX_GENRES = 3;

const buildBars = (title, categories) => ({
  title,
  items: categories.slice(0, MAX_BARS).map(({ category, percentage }) => ({ label: category.name, percentage })),
});

/** ADN cultural de alguien: solo datos que ya están en su perfil público si lo enseña. */
export const buildDnaContent = (name, { categories, genres, decade, community }) => ({
  eyebrow: 'ADN cultural',
  title: name,
  stamp: null,
  bars: buildBars('Reparto por categoría', categories),
  facts: [
    genres.length > 0 && { label: 'Géneros favoritos', value: genres.slice(0, MAX_GENRES).map((genre) => genre.name).join(', ') },
    decade && { label: 'Década preferida', value: formatDecade(decade.year) },
    community && { label: 'Al votar', value: getVerdictText(community.verdict, false) },
  ].filter(Boolean),
});

/** Enlace de comparación: la ve cualquiera a quien le llegue, así que no lleva la afinidad. */
export const buildInvitationContent = ({ name, rated_count: ratedCount }) => ({
  eyebrow: null,
  title: '¿Cuánto nos parecemos?',
  stamp: '?',
  bars: null,
  facts: [
    { label: 'Te invita a comparar gustos', value: name },
    { label: 'Ha valorado', value: formatTitles(ratedCount) },
  ],
});

/** Resultado de una comparación, para quien ya lo ha visto. */
export const buildComparisonContent = (names, { percentage, common, categories }) => {
  const compared = categories.filter((entry) => entry.percentage !== null);

  return {
    eyebrow: '¿Cuánto nos parecemos?',
    title: new Intl.ListFormat('es').format(names),
    stamp: `${percentage} %`,
    bars: compared.length > 0 ? buildBars('Afinidad por categoría', compared) : null,
    facts: [{ label: 'Hemos valorado los dos', value: formatTitles(common) }],
  };
};
