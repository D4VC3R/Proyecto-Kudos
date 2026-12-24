// Lo que falta para adelantar a quien va justo delante, o `null` si no hay nadie.
export const missingKudosText = ({ rank, kudos_to_next: missing }) => (
  missing === null ? null : `te ${missing === 1 ? 'falta' : 'faltan'} ${missing} para el ${rank - 1}`
);
