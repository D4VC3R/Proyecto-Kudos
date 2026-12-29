import { useState, useEffect, useLayoutEffect } from 'react';
import { useParams } from 'react-router-dom';
import { useNextCategoryItem } from '../categories/useCategoryQueries.js';
import { useRatingInput } from '../votes/useRatingInput.js';
import { useCreateVote, useDeleteVote, useUpdateVote } from '../votes/useVoteMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { isTextField } from '../../lib/shortcuts.js';

// Pasos de la votación: la nota y, si no se conoce el título, el interés.
export const VOTE_STEPS = { RATE: 'rate', INTEREST: 'interest' };

// Las teclas de atajo no se aplican mientras se escribe (p. ej., en los comentarios).
const isTypingTarget = (target) => isTextField(target) || target.tagName === 'SELECT';

// Teclado: las cifras de la nota, Intro para confirmarla y N para «No lo conozco»; en el paso de interés, 1/2 y Esc para
// volver a la nota, que no se envía hasta confirmarla.
// Al guardarse el voto se muestra «¡Hecho!» (con los kudos ganados) hasta que llega el ítem siguiente.
export const useVotePage = () => {
  const { categorySlug } = useParams();
  const [showComments, setShowComments] = useState(false);
  const [step, setStep] = useState(VOTE_STEPS.RATE);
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

  // Antes de pintar: si no, el ítem nuevo saldría un instante con la nota o el paso del anterior.
  useLayoutEffect(() => {
    setShowComments(false);
    setStep(VOTE_STEPS.RATE);
    ratingInput.change(savedRating);
    // Solo al cambiar de ítem o de voto guardado: `ratingInput` es otro en cada render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [item?.id, savedRating]);

  // En un móvil bajo hay que desplazarse para llegar a los botones: sin volver arriba, el paso o el título siguiente
  // saldría con la pregunta fuera de la vista.
  useLayoutEffect(() => {
    if (hasInteracted) window.scrollTo(0, 0);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [item?.id, step]);

  const goTo = (nextStep) => {
    setHasInteracted(true);
    setStep(nextStep);
  };
  const handleUnknown = () => goTo(VOTE_STEPS.INTEREST);
  const handleBack = () => goTo(VOTE_STEPS.RATE);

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
  const handleRemove = () => {
    setHasInteracted(true);
    deleteVote(item.user_vote.id);
  };
  const handleWant = () => submit({ type: 'want' });
  const handleNotInterested = () => submit({ type: 'not_interested' });
  const toggleComments = () => setShowComments((prev) => !prev);

  useEffect(() => {
    if (!item) return undefined;

    const handleKeyDown = (event) => {
      if (event.defaultPrevented || event.repeat || event.ctrlKey || event.metaKey || event.altKey) return;
      if (isBusy || isDone || isTypingTarget(event.target)) return;

      const key = event.key.toLowerCase();

      if (step === VOTE_STEPS.RATE) {
        if (key === 'n') {
          event.preventDefault();
          handleUnknown();
        } else {
          ratingInput.handleKey(event, handleConfirm);
        }
        return;
      }

      if (key === 'escape') {
        event.preventDefault();
        handleBack();
      } else if (key === '1') {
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
      savedRating,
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
