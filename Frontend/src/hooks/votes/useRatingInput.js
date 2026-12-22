import { useRef, useState } from 'react';
import { typeDigit } from '../../lib/ratingDial.js';

/**
 * Nota elegida en el dial y aún sin confirmar, con el teclado incluido: las cifras la escriben e Intro la confirma.
 *
 * @param {number|null} savedRating Nota con la que empieza, o null sin nota.
 * @returns {object} `rating`, `dialRef` (el control que recibe el foco), `change` (fijar la nota) y `handleKey`, que
 * recibe el evento de teclado y lo que hay que hacer al confirmar.
 */
export const useRatingInput = (savedRating = null) => {
  const [rating, setRating] = useState(savedRating);
  // Lo que se lleva escrito de la nota, o null si se ha elegido de otra forma.
  const typedRef = useRef(null);
  const dialRef = useRef(null);

  const change = (value) => {
    typedRef.current = null;
    setRating(value);
  };

  const handleKey = (event, onConfirm) => {
    if (event.defaultPrevented || event.repeat || event.ctrlKey || event.metaKey || event.altKey) return;

    if (/^\d$/.test(event.key)) {
      event.preventDefault();
      typedRef.current = typeDigit(typedRef.current, Number(event.key));
      setRating(typedRef.current);
      // Con el foco en el dial, el lector de pantalla lee la nota escrita y las flechas la ajustan.
      dialRef.current?.focus({ preventScroll: true });
    } else if (event.key === 'Enter' && rating !== null && !event.target.closest('a, button')) {
      event.preventDefault();
      onConfirm();
    }
  };

  return { rating, dialRef, change, handleKey };
};
