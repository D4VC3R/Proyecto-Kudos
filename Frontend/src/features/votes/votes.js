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
