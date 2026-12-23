import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { getTodayDateString } from './wishlist.js';
import { usePickWishlistVote } from '../votes/useVoteMutations.js';
import { useAvailableWishlistTotal, VOTE_KEYS } from '../votes/useVoteQueries.js';

/**
 * «Elige por mí»: propone al azar un ítem ya disponible de la wishlist. Lo elige la API entre todos, no solo entre
 * las páginas cargadas.
 *
 * @param {object} filters - Filtros de la lista que se está viendo (`type` y, si lo hay, `category_slug`), memorizados:
 * al cambiar, se descarta la propuesta en camino.
 * @param {object} options
 * @param {boolean} options.enabled - `false` mientras los filtros no son definitivos.
 * @return {object} `canPick` (hay algo que proponer), `isPicking`, `pick` (el voto propuesto; `null` con el modal
 * cerrado), `hasAnother` (hay más de uno), `error` (el de «Otra», para el modal) y las acciones `handlePick`,
 * `handlePickAnother` y `handleClosePick`.
 */
export const useWishlistPick = (filters, { enabled = true } = {}) => {
  const queryClient = useQueryClient();
  const availableFilters = { ...filters, available_on: getTodayDateString() };
  const { data: total = 0, isPlaceholderData } = useAvailableWishlistTotal(availableFilters, { enabled });
  const { mutate, reset, isPending } = usePickWishlistVote();
  const [pick, setPick] = useState(null);
  const [hasAnother, setHasAnother] = useState(false);
  const [error, setError] = useState(null);

  // Con el total del filtro anterior aún no se sabe si el nuevo tiene algo.
  const isPicking = isPending || isPlaceholderData;

  // Una propuesta pedida con el filtro anterior puede no cumplir el nuevo: si aún no ha llegado, se descarta.
  useEffect(() => reset(), [filters, reset]);

  const refreshWishlist = () => queryClient.invalidateQueries({ queryKey: VOTE_KEYS.myVotesList() });

  const handlePick = () => {
    if (isPicking) return;
    setError(null);
    mutate({ filters: availableFilters }, {
      onSuccess: ({ data, meta }) => {
        if (data.length > 0) {
          setHasAnother(meta.total > 1);
          setPick(data[0]);
          return;
        }
        // La lista ha cambiado en otra pestaña o dispositivo.
        toast.error('Ya no queda nada disponible en tu wishlist.');
        refreshWishlist();
      },
      onError: ({ message }) => toast.error(message),
    });
  };

  const handlePickAnother = () => {
    if (isPicking) return;
    setError(null);
    mutate({ filters: availableFilters, excludeItemId: pick.item_id }, {
      onSuccess: ({ data }) => {
        if (data.length > 0) {
          setPick(data[0]);
          return;
        }
        setHasAnother(false);
        setError('Ya no queda nada más disponible en tu wishlist.');
        refreshWishlist();
      },
      onError: ({ message }) => setError(message),
    });
  };

  // `reset` descarta la respuesta en camino, que volvería a abrir el modal.
  const handleClosePick = () => {
    reset();
    setPick(null);
    setError(null);
  };

  return { canPick: total > 0, isPicking, pick, hasAnother, error, handlePick, handlePickAnother, handleClosePick };
};
