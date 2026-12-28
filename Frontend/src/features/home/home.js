import { formatCount } from '../../lib/formatters.js';
import { formatMissingTitles } from '../../lib/text.js';
import { VIDEO_CATEGORIES } from '../categories/exploreFilters.js';
import { buildStepPath, ONBOARDING_STEPS } from '../onboarding/onboarding.js';
import { getSettingsPath } from '../profile/profileTabs.js';

// Filas de "Para ti" de la portada.

// Inicio del título según el motivo de la fila; detrás va el nombre del ítem de origen, si lo tiene.
const REASON_TITLES = {
  rating: 'Porque te gustó',
  wishlist: 'Porque quieres ver',
  affinity: 'A tus almas gemelas les encanta…',
  popular: 'Populares',
};

// Una fila por grupo con ítems: `title`, `because` (nombre del ítem de origen o null) e `items`.
export const getForYouRows = (groups = []) => groups
  .filter((group) => group.items?.length)
  .map((group) => ({
    key: group.because?.id ?? group.reason,
    title: REASON_TITLES[group.reason],
    because: group.because?.name ?? null,
    items: group.items,
  }));

// Textos de «Lo tuyo»: null mientras cargan. Si su petición falla, dicen qué hay en la página a la que llevan.
// Caben en una línea a 320 px (unos 38 caracteres), que es la altura reservada.

export const getDnaText = ({ dna, isError }) => {
  if (!dna) return isError ? 'Lo que dicen tus notas de ti' : null;
  if (dna.missing > 0) return `${formatMissingTitles(dna.missing)} para tener tu ADN`;
  return `Tu arquetipo: ${dna.archetype.name}`;
};

// `meta` es la de la lista de personas afines, que solo se pide si están activadas y no incluye a las ya conectadas.
export const getSoulmatesText = ({ isActivated, meta, isError }) => {
  if (isActivated === false) return 'Actívalo y verás gente con tus gustos';
  if (!meta) return isError ? 'Gente con tus gustos' : null;
  if (meta.missing_votes > 0) return `${formatMissingTitles(meta.missing_votes)} para encontrarlas`;
  if (meta.total === 0) return 'Nadie nuevo con tus gustos por ahora';
  return `${meta.total === 1 ? '1 persona' : `${formatCount(meta.total)} personas`} con tus gustos`;
};

export const getUnreadText = (count) => {
  if (!count) return null;
  return count === 1 ? '1 mensaje sin leer' : `${formatCount(count)} mensajes sin leer`;
};

// Las plataformas solo sirven para películas y series.
export const usesPlatforms = (profile) => profile.interests.some((slug) => VIDEO_CATEGORIES.includes(slug));

/**
 * Puntos de «Completa tu Kudos». Un dato sin definir es que su petición ha fallado: ese punto no sale, porque no se sabe
 * si está hecho.
 */
export const getGettingStartedPoints = ({ profile, dna, imports, providers }) => [
  { label: 'Elige tus intereses', to: buildStepPath(ONBOARDING_STEPS.INTERESTS), isDone: profile.interests.length > 0 },
  dna && { label: 'Valora títulos y consigue tu ADN', to: '/descubrir', isDone: dna.missing === 0 },
  imports && { label: 'Importa tus notas de otra web', to: '/importar', isDone: imports.some(({ counts }) => counts.imported > 0) },
  { label: 'Decide qué compartes', to: buildStepPath(ONBOARDING_STEPS.SOCIAL), isDone: profile.social_settings_decided },
  usesPlatforms(profile) && providers?.length > 0 && {
    label: 'Elige tus plataformas', to: getSettingsPath('platforms'), isDone: profile.watch_provider_ids.length > 0,
  },
].filter(Boolean);
