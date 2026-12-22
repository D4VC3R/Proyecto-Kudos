import React from 'react';
import { RATING_ZONES } from '../../lib/constants.js';
import { angleToRating, dragToRating, getRatingWord, getRatingZone, pointToAngle, ratingToAngle } from '../../lib/ratingDial.js';

const SIZE = 240;
const CENTER = SIZE / 2;
const RING_RADIUS = 97;
const EDGE_RADIUS = 117;

// Arco del dial entre dos notas: un círculo con un solo trazo, girado hasta donde empieza.
const Arc = ({ from, to, ...props }) => (
  <circle
    cx={CENTER}
    cy={CENTER}
    fill="none"
    stroke="currentColor"
    pathLength={360}
    strokeDasharray={`${ratingToAngle(to) - ratingToAngle(from)} 360`}
    transform={`rotate(${ratingToAngle(from) - 90} ${CENTER} ${CENTER})`}
    {...props}
  />
);

/**
 * Dial para elegir una nota de 0 a 100. `rating` es null sin nota; `ref` apunta al control que recibe el foco.
 *
 * El teclado y los lectores de pantalla usan un `<input type="range">` invisible encima del dibujo: trae el papel de
 * `slider`, las flechas, Re Pág, Av Pág, Inicio y Fin, y los gestos de los lectores en el móvil. El puntero no lo toca,
 * porque un `range` solo sabe arrastrar en línea recta: lo recoge el anillo.
 */
const RatingDial = ({ rating, onChange, disabled = false, ref }) => {
  const hasRating = rating !== null;

  const angleOf = (event) => {
    const box = event.currentTarget.ownerSVGElement.getBoundingClientRect();
    return pointToAngle(event.clientX - box.x - box.width / 2, event.clientY - box.y - box.height / 2);
  };

  const handlePointerDown = (event) => {
    if (!event.isPrimary || event.button !== 0) return;
    // Sin esto, el ratón se lleva el foco del `input` y empieza a seleccionar texto.
    event.preventDefault();
    event.currentTarget.setPointerCapture(event.pointerId);
    ref.current.focus({ preventScroll: true });
    onChange(angleToRating(angleOf(event)));
  };

  const handlePointerMove = (event) => {
    if (event.currentTarget.hasPointerCapture(event.pointerId)) onChange(dragToRating(angleOf(event), rating));
  };

  return (
    <div className="relative mx-auto size-60 select-none">
      <input
        ref={ref}
        type="range"
        min={0}
        max={100}
        // Sin nota arranca en el centro: desde el 0, la tecla Inicio no cambiaría nada y no se podría elegir el 0.
        value={rating ?? 50}
        onChange={(event) => onChange(Number(event.target.value))}
        disabled={disabled}
        aria-label="Tu nota"
        aria-valuetext={hasRating ? `${rating} de 100, ${getRatingWord(rating)}` : 'Sin nota'}
        className="peer pointer-events-none absolute inset-0 size-full opacity-0"
      />
      <svg
        viewBox={`0 0 ${SIZE} ${SIZE}`}
        aria-hidden="true"
        className="pointer-events-none size-full touch-none rounded-full peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2"
      >
        {RATING_ZONES.map(({ from, to, color }) => (
          <Arc key={from} from={from} to={to} r={EDGE_RADIUS} strokeWidth={4} className={color} />
        ))}
        <Arc from={0} to={100} r={RING_RADIUS} strokeWidth={28} className="text-line" />
        {hasRating && RATING_ZONES.filter(({ from }) => rating > from).map(({ from, to, color }) => (
          <Arc key={from} from={from} to={Math.min(rating, to)} r={RING_RADIUS} strokeWidth={28} className={color} />
        ))}
        <circle cx={CENTER} cy={CENTER} r={70} className="fill-canvas" />
        {hasRating && (
          <circle
            cx={CENTER}
            cy={CENTER - RING_RADIUS}
            r={14}
            strokeWidth={4}
            fill="currentColor"
            transform={`rotate(${ratingToAngle(rating)} ${CENTER} ${CENTER})`}
            className={`stroke-surface ${getRatingZone(rating).color}`}
          />
        )}
        {/* Lo que se toca: un anillo invisible, más ancho que el dibujado. */}
        <circle
          data-dial-ring
          cx={CENTER}
          cy={CENTER}
          r={CENTER - 23}
          strokeWidth={46}
          fill="none"
          stroke="transparent"
          pointerEvents={disabled ? 'none' : 'stroke'}
          onPointerDown={handlePointerDown}
          onPointerMove={handlePointerMove}
          className="cursor-pointer"
        />
      </svg>
      <div aria-hidden="true" className="pointer-events-none absolute inset-0 grid place-content-center text-center">
        <span className="font-display text-5xl font-semibold leading-none tabular-nums text-ink">{hasRating ? rating : '–'}</span>
        <span className="mt-1 min-h-5 text-small text-ink-muted">{hasRating && getRatingWord(rating)}</span>
      </div>
    </div>
  );
};

export default RatingDial;
