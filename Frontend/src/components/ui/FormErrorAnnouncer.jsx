import React, { useEffect, useRef } from 'react';
import { formatErrorAnnouncement, getFieldErrorMessages, getNewErrorFields } from '../../lib/formErrors.js';

// Etiqueta visible del campo del error: react-hook-form guarda su elemento en `ref`.
const getFieldLabel = (error) => error?.ref?.labels?.[0]?.textContent ?? '';

// Espera para que el lector de pantalla termine de leer el campo que recibe el foco antes de anunciar.
const ANNOUNCE_DELAY_MS = 500;

/**
 * Región `aria-live` (una por formulario, y cada página tiene uno) que anuncia los errores que aparecen sin
 * que el foco vaya a su campo: los del backend (`setError` tras un 422) y los que cambian al corregir un
 * campo después de enviar. Los de un envío fallido no se anuncian: react-hook-form lleva el foco al primer
 * campo con error y el lector lee su mensaje (`aria-describedby`), así que se oirían dos veces.
 *
 * @param {object} props
 * @param {object} props.errors `formState.errors` de react-hook-form.
 * @param {number} props.submitCount `formState.submitCount`: si ha cambiado, los errores son del envío.
 */
const FormErrorAnnouncer = ({ errors, submitCount }) => {
  const regionRef = useRef(null);
  const previousMessages = useRef({});
  const previousSubmitCount = useRef(submitCount);
  const announcedMessages = useRef([]);
  const timer = useRef(null);

  // Sin dependencias a propósito: react-hook-form cambia `errors` sin cambiar su referencia, así que se
  // compara el texto de los mensajes en cada render.
  useEffect(() => {
    const region = regionRef.current;
    const current = getFieldErrorMessages(errors);
    const fresh = getNewErrorFields(previousMessages.current, current);
    const fromSubmit = submitCount !== previousSubmitCount.current;
    previousMessages.current = current;
    previousSubmitCount.current = submitCount;

    if (fresh.length > 0 && !fromSubmit) {
      // Se vacía antes de escribir para que un mismo texto se vuelva a anunciar.
      clearTimeout(timer.current);
      region.textContent = '';
      announcedMessages.current = fresh.map((name) => current[name]);
      const text = formatErrorAnnouncement(fresh.map((name) => ({ label: getFieldLabel(errors[name]), message: current[name] })));
      timer.current = setTimeout(() => {
        region.textContent = text;
      }, ANNOUNCE_DELAY_MS);
      return;
    }

    // Un error ya corregido no se queda en la región, donde se encontraría al recorrer la página.
    const values = Object.values(current);
    if (announcedMessages.current.length > 0 && !announcedMessages.current.some((message) => values.includes(message))) {
      clearTimeout(timer.current);
      region.textContent = '';
      announcedMessages.current = [];
    }
  });

  useEffect(() => () => clearTimeout(timer.current), []);

  return <p ref={regionRef} aria-live="polite" aria-atomic="true" className="sr-only" />;
};

export default FormErrorAnnouncer;
