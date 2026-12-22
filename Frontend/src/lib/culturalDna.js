// "Años 90" solo sirve para las décadas en las que las dos cifras no dan lugar a dudas.
export const formatDecade = (year) => (year >= 1920 && year <= 1990 ? `Años ${year - 1900}` : `Años ${year}`);

export const formatTitles = (count) => (count === 1 ? '1 título' : `${count} títulos`);

const VERDICTS = {
  stricter: { own: 'Eres más exigente que la comunidad', other: 'Es más exigente que la comunidad' },
  more_generous: { own: 'Puntúas más alto que la comunidad', other: 'Puntúa más alto que la comunidad' },
  similar: { own: 'Puntúas parecido a la comunidad', other: 'Puntúa parecido a la comunidad' },
};

/**
 * Cómo puntúa alguien frente a la comunidad.
 *
 * @param {'stricter'|'more_generous'|'similar'} verdict `community.verdict` del ADN.
 * @param {boolean} isOwn Si quien lo lee es su dueño.
 */
export const getVerdictText = (verdict, isOwn) => VERDICTS[verdict][isOwn ? 'own' : 'other'];
