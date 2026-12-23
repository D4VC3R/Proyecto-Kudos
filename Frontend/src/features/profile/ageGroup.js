/**
 * Grupo de edad de hoy, con la regla de `Profile::ageGroup()` de la API: 'minor' de 14 a 17 años, 'adult' desde 18 y null
 * sin fecha o con menos de 14.
 *
 * @param {string | null | undefined} birthdate `Y-m-d`.
 * @param {string} [today] `Y-m-d`; por defecto, el día en UTC, como en la API.
 */
export const getAgeGroup = (birthdate, today = new Date().toISOString().slice(0, 10)) => {
  // Las fechas se comparan como texto, así que da igual que el 29 de febrero no exista en el año de nacimiento.
  const bornBy = (years) => `${Number(today.slice(0, 4)) - years}${today.slice(4)}`;

  if (!birthdate || birthdate > bornBy(14)) return null;
  return birthdate > bornBy(18) ? 'minor' : 'adult';
};
