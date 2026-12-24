// Lo que falta para adelantar a quien va justo delante, o `null` si no hay nadie. Hacen falta sus kudos más uno: con
// empate, va antes la cuenta más antigua.
export const missingKudosText = ({ rank, total_kudos: mine, previous_kudos: previous }) => {
  if (previous === null) return null;
  const missing = previous - mine + 1;
  return `te ${missing === 1 ? 'falta' : 'faltan'} ${missing} para el ${rank - 1}`;
};
