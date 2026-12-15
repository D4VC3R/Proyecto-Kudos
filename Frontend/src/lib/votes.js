import { VOTE_LEVELS } from './constants.js';

/**
 * Nivel de valoración de una nota. Las notas antiguas van de medio en medio punto: se redondean al nivel más cercano,
 * igual que en el reparto de notas de la API (`ItemStatsService::scoreDistribution`).
 *
 * @param {number|null|undefined} score
 * @returns {object|null} El nivel de `VOTE_LEVELS`, o null sin nota.
 */
export const getScoreLevel = (score) => {
  if (score === null || score === undefined) return null;
  const position = Math.min(VOTE_LEVELS.length, Math.max(1, Math.round(Number(score) / 2)));
  return VOTE_LEVELS[position - 1];
};

/**
 * Tipo de voto del usuario en un ítem, con el valor heredado `skip` como `not_interested`.
 *
 * @param {{type: string}|null|undefined} userVote
 * @returns {'vote'|'want'|'not_interested'|null}
 */
export const getVoteType = (userVote) => {
  if (!userVote) return null;
  return userVote.type === 'skip' ? 'not_interested' : userVote.type;
};
