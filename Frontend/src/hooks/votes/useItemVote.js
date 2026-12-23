import { useRef, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useCreateVote, useDeleteVote, useUpdateVote } from './useVoteMutations.js';
import { CHAT_KEYS } from '../chat/useUnreadMessages.js';
import { ITEM_KEYS } from '../items/useItemQueries.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { withItemVote } from '../../lib/chat.js';
import { getVoteType } from '../../lib/votes.js';

/**
 * Lógica del voto del usuario desde la ficha de un ítem o desde un mensaje que lo recomienda: poner, cambiar y quitar la
 * nota, activar o desactivar «La quiero» (`want`) y deshacer un «No me interesa» (`not_interested`), que desde aquí no se
 * puede marcar.
 *
 * @param {object} item El ítem, con `user_vote` si el usuario ya ha votado.
 * @returns {object} `state` (sesión, tipo de voto y nota actuales, kudos del último voto y estado del modal de valorar)
 * `actions` y `refs` (la barra de acciones y el botón «Deshacer»).
 */
export const useItemVote = (item) => {
  const queryClient = useQueryClient();
  const location = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);

  const { mutate: createVote, isPending: isCreating } = useCreateVote();
  const { mutate: updateVote, isPending: isUpdating } = useUpdateVote();
  const { mutate: deleteVote, isPending: isDeleting } = useDeleteVote();
  const isBusy = isCreating || isUpdating || isDeleting;

  const [isRating, setIsRating] = useState(false);
  const [rateError, setRateError] = useState(null);
  const [kudosAwarded, setKudosAwarded] = useState(0);
  const barRef = useRef(null);
  const undoRef = useRef(null);

  const userVote = item.user_vote ?? null;
  const voteType = getVoteType(userVote);

  // El voto de la respuesta se guarda ya en la ficha y en los mensajes, sin esperar a que se vuelvan a pedir: si no, otro
  // clic seguido saldría del voto anterior (cambiaría uno ya borrado o crearía uno que ya existe).
  const saveUserVote = (vote) => {
    queryClient.setQueryData(ITEM_KEYS.detail(item.id), (old) => (
      old?.data ? { ...old, data: { ...old.data, user_vote: vote } } : old
    ));
    queryClient.setQueriesData({ queryKey: CHAT_KEYS.allMessages }, (old) => old && withItemVote(old, item.id, vote));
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
        const { id, type, rating, voted_at } = response.data;
        saveUserVote({ id, type, rating, voted_at });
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
        // «Deshacer» desaparece con el voto: si tiene el foco, pasa a la barra para que el Tab siga desde ella.
        if (undoRef.current && undoRef.current === document.activeElement) barRef.current?.focus({ preventScroll: true });
        saveUserVote(undefined);
        handleCloseRate();
      },
      onError: handleError,
    });
  };

  const handleRate = (rating) => {
    if (isBusy) return;
    if (voteType === 'vote' && userVote.rating === rating) {
      handleCloseRate();
      return;
    }
    setVote({ type: 'vote', rating });
  };

  const handleToggleWant = () => {
    if (isBusy) return;
    if (voteType === 'want') handleRemove();
    else setVote({ type: 'want' });
  };

  return {
    state: {
      isAuthenticated,
      loginLinkState: buildAuthLinkState(location),
      voteType,
      rating: voteType === 'vote' ? userVote.rating : null,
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
      handleToggleWant,
    },
    refs: { barRef, undoRef },
  };
};
