import { useState } from 'react';
import { useUpdateVote } from './useVoteMutations.js';

/**
 * Poner o cambiar la nota de un voto desde un listado. `open(vote)` abre el modal y `modalProps` es lo que recibe
 * `RateModal`.
 */
export const useRateVote = () => {
  const [vote, setVote] = useState(null);
  const [error, setError] = useState(null);
  const { mutate: updateVote, isPending } = useUpdateVote();

  const close = () => {
    setError(null);
    setVote(null);
  };

  const onRate = (rating) => {
    if (rating === vote.rating) {
      close();
      return;
    }
    setError(null);
    updateVote(
      { id: vote.id, data: { type: 'vote', rating } },
      { onSuccess: close, onError: (requestError) => setError(requestError.message) },
    );
  };

  return {
    open: setVote,
    modalProps: {
      isOpen: !!vote,
      onClose: close,
      itemName: vote?.item?.name,
      savedRating: vote?.rating,
      onRate,
      isBusy: isPending,
      error,
    },
  };
};
