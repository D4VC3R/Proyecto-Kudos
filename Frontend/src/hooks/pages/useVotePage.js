import { useState, useEffect, useRef } from 'react';
import { useParams } from 'react-router-dom';
import { useNextCategoryItem } from '../categories/useCategoryQueries.js';
import { useCreateVote, useDeleteVote, useUpdateVote } from '../votes/useVoteMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { VOTE_STEPS } from '../../lib/constants.js';
import { typeDigit } from '../../lib/ratingDial.js';
import { isTextField } from '../../lib/shortcuts.js';

// Las teclas de atajo no se aplican mientras se escribe (p. ej., en los comentarios).
const isTypingTarget = (target) => isTextField(target) || target.tagName === 'SELECT';

/**
 * Hook personalizado para manejar la lógica de la página de votación.
 * Encapsula la obtención del siguiente ítem a votar, la votación en dos pasos ("¿Lo conoces?" y después valorar
 * o indicar interés), los atajos de teclado y la lógica de mostrar/ocultar comentarios.
 *
 * Teclado: S/N en el paso 1; las cifras de la nota e Intro para confirmarla al valorar; 1/2 en el paso de interés; Esc
 * vuelve al paso 1. La nota elegida no se envía hasta confirmarla.
 * Al guardarse el voto se muestra «¡Hecho!» (con los kudos ganados) hasta que llega el ítem siguiente.
 *
 * @returns {object} Objeto con el estado y funciones necesarias para la página de votación.
 * - state: Contiene el slug de la categoría, el ítem actual a votar, el paso de la votación, si se están mostrando los comentarios, estados de carga, `isNotFound` (la categoría no existe) y `remainingCount` (cuántos quedan por votar, o null si el backend no lo envía).
 * - actions: Funciones para avanzar/volver entre pasos, elegir la nota, confirmarla o quitarla, votar (wishlist o "no me interesa") y el toggle de comentarios.
 * - refs: `dial`, el control de la nota.
 * */
export const useVotePage = () => {
  const { categorySlug } = useParams();
  const [showComments, setShowComments] = useState(false);
  const [step, setStep] = useState(VOTE_STEPS.KNOW);
  // Nota elegida sin confirmar, y lo que se lleva escrito de ella con el teclado (null si se ha elegido de otra forma).
  const [rating, setRating] = useState(null);
  const typedRef = useRef(null);
  const dialRef = useRef(null);
  // Voto guardado del ítem en pantalla (`{ itemId, kudosAwarded }`) y si ya se ha pulsado algo (para llevar el foco a la pregunta).
  const [done, setDone] = useState(null);
  const [hasInteracted, setHasInteracted] = useState(false);
  const kudos = useSessionStore((s) => s.user?.total_kudos ?? 0);

  const { data, isLoading, isFetching, error } = useNextCategoryItem(categorySlug);
  const { mutate: createVote, isPending: isCreating } = useCreateVote();
  const { mutate: updateVote, isPending: isUpdating } = useUpdateVote();
  const { mutate: deleteVote, isPending: isRemoving } = useDeleteVote();
  const isPending = isCreating || isUpdating || isRemoving;

  const item = data?.data;
  const savedRating = item?.user_vote?.rating ?? null;
  const isBackgroundUpdating = isFetching && !isLoading;
  // Bloquea botones y teclado mientras se envía el voto o llega el siguiente ítem.
  const isBusy = isPending || isFetching;
  // El panel «¡Hecho!» se va solo al llegar el ítem siguiente, porque el `itemId` guardado ya no coincide.
  const isDone = done !== null && done.itemId === item?.id;
  // Total real por votar, incluido el ítem en pantalla. Con el «¡Hecho!» ese ítem ya cuenta como votado,
  // así que el contador baja sin esperar a que llegue el siguiente.
  const remainingTotal = data?.meta?.remaining_total;
  const remainingCount = typeof remainingTotal === 'number' ? Math.max(0, remainingTotal - (isDone ? 1 : 0)) : null;

  useEffect(() => {
    setShowComments(false);
    setStep(VOTE_STEPS.KNOW);
    setRating(savedRating);
    typedRef.current = null;
  }, [item?.id, savedRating]);

  const handleKnown = () => {
    setHasInteracted(true);
    setStep(VOTE_STEPS.RATE);
  };

  const handleUnknown = () => {
    setHasInteracted(true);
    setStep(VOTE_STEPS.INTEREST);
  };

  const handleBack = () => {
    setHasInteracted(true);
    setStep(VOTE_STEPS.KNOW);
  };

  const submit = (payload) => {
    const itemId = item.id;
    setHasInteracted(true);
    const callbacks = {
      onSuccess: (response) => setDone({ itemId, kudosAwarded: response?.meta?.kudos_awarded ?? 0 }),
    };
    // Con un voto anterior, crear otro devolvería el que ya existe sin cambiarlo.
    if (item.user_vote) updateVote({ id: item.user_vote.id, data: payload }, callbacks);
    else createVote({ item_id: itemId, categorySlug, ...payload }, callbacks);
  };

  const handleRatingChange = (value) => {
    typedRef.current = null;
    setRating(value);
  };

  const handleConfirm = () => {
    submit({ type: 'vote', rating });
  };

  const handleRemove = () => {
    deleteVote(item.user_vote.id);
  };

  const handleWant = () => {
    submit({ type: 'want' });
  };

  const handleNotInterested = () => {
    submit({ type: 'not_interested' });
  };

  const toggleComments = () => {
    setShowComments((prev) => !prev);
  };

  useEffect(() => {
    if (!item) return undefined;

    const handleKeyDown = (event) => {
      if (event.defaultPrevented || event.repeat || event.ctrlKey || event.metaKey || event.altKey) return;
      if (isBusy || isDone || isTypingTarget(event.target)) return;

      const key = event.key.toLowerCase();

      if (step === VOTE_STEPS.KNOW) {
        if (key === 's') {
          event.preventDefault();
          handleKnown();
        } else if (key === 'n') {
          event.preventDefault();
          handleUnknown();
        }
        return;
      }

      if (key === 'escape') {
        event.preventDefault();
        handleBack();
        return;
      }

      if (step === VOTE_STEPS.RATE) {
        if (/^\d$/.test(key)) {
          event.preventDefault();
          typedRef.current = typeDigit(typedRef.current, Number(key));
          setRating(typedRef.current);
          // Con el foco en el dial, el lector de pantalla lee la nota escrita y las flechas la ajustan.
          dialRef.current?.focus({ preventScroll: true });
        } else if (key === 'enter' && rating !== null && !event.target.closest('a, button')) {
          event.preventDefault();
          handleConfirm();
        }
        return;
      }

      if (key === '1') {
        event.preventDefault();
        handleWant();
      } else if (key === '2') {
        event.preventDefault();
        handleNotInterested();
      }
    };

    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [item, step, rating, isBusy, isDone, categorySlug, createVote, updateVote]);

  return {
    state: {
      categorySlug,
      item,
      step,
      rating,
      hasSavedRating: savedRating !== null,
      showComments,
      isLoading,
      isNotFound: error?.status === 404,
      isPending,
      isBusy,
      isBackgroundUpdating,
      isDone,
      kudosAwarded: isDone ? done.kudosAwarded : 0,
      kudos,
      hasInteracted,
      remainingCount,
    },
    actions: {
      handleKnown,
      handleUnknown,
      handleBack,
      handleRatingChange,
      handleConfirm,
      handleRemove,
      handleWant,
      handleNotInterested,
      toggleComments,
    },
    refs: { dial: dialRef },
  };
};
