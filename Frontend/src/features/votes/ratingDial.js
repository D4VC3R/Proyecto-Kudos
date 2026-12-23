// Palabra de cada nota de 0 a 100: vale la última cuyo `from` no la supera.
const RATING_WORDS = [
  { from: 0, label: 'No me gustó' },
  { from: 30, label: 'Flojo' },
  { from: 50, label: 'Bien' },
  { from: 70, label: 'Muy bien' },
  { from: 90, label: 'Me encantó' },
];

// Zonas de color de las notas: el dial y el reparto de la ficha.
export const RATING_ZONES = [
  { from: 0, to: 50, color: 'text-rating-low' },
  { from: 50, to: 80, color: 'text-rating-mid' },
  { from: 80, to: 100, color: 'text-rating-high' },
];

// Los ángulos van en grados desde arriba y en el sentido de las agujas del reloj. El 0 y el 100 se juntan arriba,
// separados por este hueco.
const GAP = 20;
const DEGREES_PER_POINT = (360 - GAP) / 100;

/** Ángulo del punto (x, y) visto desde el centro del dial, con la `y` hacia abajo como en la pantalla. */
export const pointToAngle = (x, y) => (Math.atan2(x, -y) * (180 / Math.PI) + 360) % 360;

export const ratingToAngle = (rating) => GAP / 2 + rating * DEGREES_PER_POINT;

/** Nota de un ángulo. Dentro del hueco, la del extremo más cercano. */
export const angleToRating = (angle) =>
  Math.min(100, Math.max(0, Math.round((angle - GAP / 2) / DEGREES_PER_POINT)));

/**
 * Nota al arrastrar hasta un ángulo. Un cambio de más de media vuelta es que el dedo ha cruzado el hueco: la nota se
 * queda en el extremo del que venía, en lugar de saltar de 100 a 0 o al revés.
 */
export const dragToRating = (angle, previous) => {
  const rating = angleToRating(angle);
  if (Math.abs(rating - previous) <= 50) return rating;
  return previous > 50 ? 100 : 0;
};

/** Nota al escribir una cifra detrás de lo ya escrito (`null` si es la primera). Si pasa de 100, empieza otra nota. */
export const typeDigit = (typed, digit) => {
  const rating = (typed ?? 0) * 10 + digit;
  return rating > 100 ? digit : rating;
};

export const getRatingWord = (rating) => RATING_WORDS.findLast(({ from }) => rating >= from).label;

export const getRatingZone = (rating) => RATING_ZONES.findLast(({ from }) => rating >= from);
