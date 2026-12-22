import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { VOTE_INVALIDATE_KEYS } from '../votes/useVoteMutations.js';
import { useImports } from './useImportQueries.js';

const getLatestStatus = (response) => response?.data[0]?.status;

// Las notas se siguen guardando aunque se salga de `/importar`: al terminar, en cualquier página, se vuelve a pedir lo
// que cambian. Solo pregunta al servidor si la caché tiene una importación guardándose: quien no importa no pide nada.
const useImportCompletion = () => {
  const queryClient = useQueryClient();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const { data: status } = useImports({
    select: getLatestStatus,
    enabled: (query) => isAuthenticated && getLatestStatus(query.state.data) === 'importing',
  });

  const previousStatusRef = useRef(status);
  useEffect(() => {
    const wasImporting = previousStatusRef.current === 'importing';
    previousStatusRef.current = status;
    // Sin estado, la caché se ha vaciado al cambiar de sesión.
    if (!wasImporting || !status || status === 'importing') return;
    VOTE_INVALIDATE_KEYS.forEach((queryKey) => queryClient.invalidateQueries({ queryKey }));
  }, [status, queryClient]);
};

export default useImportCompletion;
