import { useState, useEffect } from 'react';
import { useParams } from 'react-router-dom';
import { useNextCategoryItem } from '../categories/useCategoryQueries.js';
import { useRatingInput } from '../votes/useRatingInput.js';
import { useCreateVote, useDeleteVote, useUpdateVote } from '../votes/useVoteMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { isTextField } from '../../lib/shortcuts.js';

// Pasos de la votación: «¿Lo conoces?» y, después, valorar o interés.
export const VOTE_STEPS = { KNOW: 'know', RATE: 'rate', INTEREST: 'interest' };

// Las teclas de atajo no se aplican mientras se escribe (p. ej., en los comentarios).
const isTypingTarget = (target) => isTextField(target) || target.tagName === 'SELECT';

// Teclado: S/N en el paso 1; las cifras de la nota e Intro para confirmarla al valorar; 1/2 en el paso de interés; Esc
// vuelve al paso 1. La nota elegida no se envía hasta confirmarla.
// Al guardarse el voto se muestra «¡Hecho!» (con los kudos ganados) hasta que llega el ítem siguiente.
export const useVotePage = () => {
  const { categorySlug } = useParams();
  const [showComments, setShowComments] = useState(false);
  const [step, setStep] = useState(VOTE_STEPS.KNOW);
  const ratingInput = useRatingInput();
  // Voto guardado del ítem en pantalla (`{ itemId, kudosAwarded }`) y si ya se ha pulsado algo (para llevar el foco a la pregunta).
  const [done, setDone] = useState(null);
  const [hasInteracted, setHasInteracted] = useState(false);
  const kudos = useSessionStore((s) => s.user?.total_kudos ?? 0);

  const { data, isLoading, isFetching, error } = useNextCategoryItem(categorySlug);
  const { mutate: createVote, isPending: isCreating } = useCreateVote();
  const { mutate: updateVote, isPending: isUpdating } = useUpdateVote();
  const { mutate: deleteVote, isPending: isRemoving } = useDeleteVote();

  const item = data?.data;
  const savedRating = item?.user_vote?.rating ?? null;
  const isBackgroundUpdating = isFetching && !isLoading;
  // Bloquea botones y teclado mientras se envía el voto o llega el siguiente ítem.
  const isBusy = isCreating || isUpdating || isRemoving || isFetching;
  // El panel «¡Hecho!» se va solo al llegar el ítem siguiente, porque el `itemId` guardado ya no coincide.
  const isDone = done !== null && done.itemId === item?.id;
  // Total real por votar, incluido el ítem en pantalla. Con el «¡Hecho!» ese ítem ya cuenta como votado,
  // así que el contador baja sin esperar a que llegue el siguiente.
  const remainingTotal = data?.meta?.remaining_total;
  const remainingCount = typeof remainingTotal === 'number' ? Math.max(0, remainingTotal - (isDone ? 1 : 0)) : null;

  useEffect(() => {
    setShowComments(false);
    setStep(VOTE_STEPS.KNOW);
    ratingInput.change(savedRating);
    // Solo al cambiar de ítem o de voto guardado: `ratingInput` es otro en cada render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [item?.id, savedRating]);

  const goTo = (nextStep) => {
    setHasInteracted(true);
    setStep(nextStep);
  };
  const handleKnown = () => goTo(VOTE_STEPS.RATE);
  const handleUnknown = () => goTo(VOTE_STEPS.INTEREST);
  const handleBack = () => goTo(VOTE_STEPS.KNOW);

  const submit = (payload) => {
    const itemId = item.id;
    setHasInteracted(true);
    const callbacks = {
      onSuccess: (response) => setDone({ itemId, kudosAwarded: response?.meta?.kudos_awarded ?? 0 }),
    };
    // Con un voto anterior, crear otro devolvería el que ya existe sin cambiarlo.
    if (item.user_vote) updateVote({ id: item.user_vote.id, data: payload }, callbacks);
    else createVote({ item_id: itemId, ...payload }, callbacks);
  };

  const handleConfirm = () => submit({ type: 'vote', rating: ratingInput.rating });
  const handleRemove = () => deleteVote(item.user_vote.id);
  const handleWant = () => submit({ type: 'want' });
  const handleNotInterested = () => submit({ type: 'not_interested' });
  const toggleComments = () => setShowComments((prev) => !prev);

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
        ratingInput.handleKey(event, handleConfirm);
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
  }, [item, step, ratingInput.rating, isBusy, isDone, createVote, updateVote]);

  return {
    state: {
      categorySlug,
      item,
      step,
      ratingInput,
      hasSavedRating: savedRating !== null,
      showComments,
      isLoading,
      isNotFound: error?.status === 404,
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
      handleConfirm,
      handleRemove,
      handleWant,
      handleNotInterested,
      toggleComments,
    },
  };
};
