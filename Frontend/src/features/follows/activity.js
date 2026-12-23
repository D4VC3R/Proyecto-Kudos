const dayOf = (dateString) => new Date(dateString).toDateString();

const belongsTo = (group, entry) => group?.type === 'rating' && entry.type === 'rating'
  && group.user.id === entry.user.id && dayOf(group.happened_at) === dayOf(entry.happened_at);

/**
 * Junta en un grupo las valoraciones seguidas de la misma persona en el mismo día. Las reseñas y las listas van solas.
 *
 * @param {object[]} entries Entradas de GET /activity de todas las páginas cargadas, de la más reciente a la más antigua.
 * @returns {object[]} Las mismas entradas; las de tipo `rating` llevan en `ratings` todas las de su grupo.
 */
export const groupActivity = (entries) => entries.reduce((groups, entry) => {
  const last = groups.at(-1);
  if (belongsTo(last, entry)) last.ratings.push(entry);
  else groups.push(entry.type === 'rating' ? { ...entry, ratings: [entry] } : entry);
  return groups;
}, []);
