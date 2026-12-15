import { useState } from 'react';
import { useLocation } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useCreateVote, useDeleteVote, useUpdateVote } from './useVoteMutations.js';
import { ITEM_KEYS } from '../items/useItemQueries.js';
import { selectIsAuthenticated, selectIsVerified, useSessionStore } from '../../store/useSessionStore.js';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { getVoteType } from '../../lib/votes.js';

/**
 * Lógica del voto del usuario desde la ficha de un ítem: poner, cambiar y quitar la nota, y activar o desactivar
 * «La quiero» (`want`) y «No me interesa» (`not_interested`).
 *
 * @param {object} item Ficha completa del ítem, con `user_vote` si el usuario ya ha votado.
 * @returns {object} `state` (sesión, tipo de voto y nota actuales, kudos del último voto y estado del modal de valorar)
 * y `actions`.
 */
export const useItemVote = (item) => {
  const queryClient = useQueryClient();
  const location = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const isVerified = useSessionStore(selectIsVerified);

  const { mutate: createVote, isPending: isCreating } = useCreateVote({ notInterestedToast: true });
  const { mutate: updateVote, isPending: isUpdating } = useUpdateVote();
  const { mutate: deleteVote, isPending: isDeleting } = useDeleteVote();
  const isBusy = isCreating || isUpdating || isDeleting;

  const [isRating, setIsRating] = useState(false);
  const [rateError, setRateError] = useState(null);
  const [kudosAwarded, setKudosAwarded] = useState(0);

  const userVote = item.user_vote ?? null;
  const voteType = getVoteType(userVote);

  // El voto de la respuesta se guarda ya en la ficha, sin esperar a que se vuelva a pedir: si no, otro clic seguido
  // saldría del voto anterior (cambiaría uno ya borrado o crearía uno que ya existe).
  const saveUserVote = (vote) => {
    queryClient.setQueryData(ITEM_KEYS.detail(item.id), (old) => (
      old?.data ? { ...old, data: { ...old.data, user_vote: vote } } : old
    ));
  };

  const handleOpenRate = () => {
    setRateError(null);
    setIsRating(true);
  };

  const handleCloseRate = () => {
    setRateError(null);
    setIsRating(false);
  };

  const startChange = () => {
    setRateError(null);
    setKudosAwarded(0);
  };

  const handleError = (error) => setRateError(error.message);

  const setVote = (data) => {
    startChange();
    const callbacks = {
      onSuccess: (response) => {
        const { id, type, score, voted_at } = response.data;
        saveUserVote({ id, type, score, voted_at });
        setKudosAwarded(response.meta?.kudos_awarded ?? 0);
        handleCloseRate();
      },
      onError: handleError,
    };
    if (userVote) updateVote({ id: userVote.id, data }, callbacks);
    else createVote({ item_id: item.id, ...data }, callbacks);
  };

  const handleRemove = () => {
    if (isBusy || !userVote) return;
    startChange();
    deleteVote(userVote.id, {
      onSuccess: () => {
        saveUserVote(undefined);
        handleCloseRate();
      },
      onError: handleError,
    });
  };

  const handleRate = (score) => {
    if (isBusy) return;
    if (voteType === 'vote' && userVote.score === score) {
      handleCloseRate();
      return;
    }
    setVote({ type: 'vote', score });
  };

  const handleToggle = (type) => {
    if (isBusy) return;
    if (voteType === type) handleRemove();
    else setVote({ type });
  };

  return {
    state: {
      isAuthenticated,
      isVerified,
      loginLinkState: buildAuthLinkState(location),
      voteType,
      score: voteType === 'vote' ? userVote.score : null,
      kudosAwarded,
      isBusy,
      isRating,
      rateError,
    },
    actions: {
      handleOpenRate,
      handleCloseRate,
      handleRate,
      handleRemove,
      handleToggleWant: () => handleToggle('want'),
      handleToggleNotInterested: () => handleToggle('not_interested'),
    },
  };
};
