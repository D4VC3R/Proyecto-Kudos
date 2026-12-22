import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useLocation } from 'react-router-dom';
import {
  useCancelImport,
  useChooseCandidate,
  useConfirmImport,
  useCreateImport,
  useUpdateImportScale,
} from '../imports/useImportMutations.js';
import { useDoubtfulRows, useImports } from '../imports/useImportQueries.js';
import { VOTE_INVALIDATE_KEYS } from '../votes/useVoteMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { countUnresolved, getUniqueRows, isImportActive } from '../../lib/imports.js';

/**
 * Lógica de la página de importar notas. La fase (`start`, `columns`, `matching`, `ready`, `importing` o `result`) sale
 * de la última importación del servidor, así que se puede salir y volver en cualquier momento.
 *
 * @returns {{state: object, actions: object, refs: object}}
 */
export const useImportPage = () => {
  const queryClient = useQueryClient();
  const location = useLocation();
  const isOnboarding = useSessionStore((s) => s.onboardingPending);

  const { data: imports = [], isLoading, isError } = useImports();
  const latest = imports[0] ?? null;
  const isActive = isImportActive(latest);

  const [serviceId, setServiceId] = useState(null);
  const [uploadError, setUploadError] = useState(null);
  // El archivo y sus columnas, si no se han reconocido.
  const [unrecognized, setUnrecognized] = useState(null);
  const [isCancelOpen, setIsCancelOpen] = useState(false);
  // La importación vista en curso en esta visita: al terminar se enseña su resultado y no el formulario.
  const [followedId, setFollowedId] = useState(null);
  if (isActive && followedId !== latest.id) setFollowedId(latest.id);

  const { mutate: createImport, isPending: isUploading } = useCreateImport();
  const { mutate: updateScale, isPending: isUpdatingScale } = useUpdateImportScale();
  const { mutate: choose, isPending: isChoosing } = useChooseCandidate();
  const { mutate: confirmImport, isPending: isConfirming } = useConfirmImport();
  const { mutate: cancelImport, isPending: isCancelling } = useCancelImport();

  const isFinished = ['completed', 'failed'].includes(latest?.status);
  const getPhase = () => {
    if (isLoading) return 'loading';
    if (isActive) return latest.status;
    if (unrecognized) return 'columns';
    return isFinished && followedId === latest.id ? 'result' : 'start';
  };
  const phase = getPhase();

  const doubtful = useDoubtfulRows(latest?.id, { enabled: phase === 'ready' && latest.counts.doubtful > 0 });
  const doubtfulRows = getUniqueRows(doubtful.data?.pages ?? []);

  // Al cambiar de fase, el control enfocado puede haber desaparecido: el foco pasa al título de la nueva. Con el modal
  // de cancelar abierto la página está inerte: se espera a que se cierre, y el foco sigue en él mientras se desvanece.
  const headingRef = useRef(null);
  const previousPhaseRef = useRef(phase);
  useEffect(() => {
    if (isCancelOpen) return;
    const previousPhase = previousPhaseRef.current;
    previousPhaseRef.current = phase;
    if (previousPhase === phase) return;

    const focused = document.activeElement;
    const isFocusLost = focused === document.body || focused.closest('dialog');
    if (previousPhase !== 'loading' && isFocusLost) headingRef.current?.focus();
    if (previousPhase === 'importing') {
      VOTE_INVALIDATE_KEYS.forEach((queryKey) => queryClient.invalidateQueries({ queryKey }));
    }
  }, [phase, isCancelOpen, queryClient]);

  const selectService = (id) => {
    setUploadError(null);
    setServiceId(id);
  };

  const upload = (data) => {
    setUploadError(null);
    createImport(data, {
      onSuccess: () => setUnrecognized(null),
      onError: (error) => {
        if (error.code === 'columns_not_recognized') setUnrecognized({ file: data.file, ...error.details });
        else setUploadError(error.message);
      },
    });
  };

  const submitColumns = ({ scale, ...columns }) => upload({
    file: unrecognized.file,
    columns: Object.fromEntries(Object.entries(columns).filter(([, position]) => position !== '')),
    scale: Number(scale),
  });

  const discardFile = () => {
    setUploadError(null);
    setUnrecognized(null);
  };

  // Los botones no se desactivan mientras se guarda, para no perder el foco: se ignoran los clics repetidos.
  const changeScale = (scale) => {
    if (!isUpdatingScale && scale !== latest.scale) updateScale({ id: latest.id, scale });
  };
  const chooseCandidate = (row, candidate) => {
    if (!isChoosing) choose({ id: latest.id, row, candidate });
  };

  return {
    state: {
      phase,
      isError,
      latest,
      lastFinished: isFinished ? latest : null,
      serviceId,
      isUploading,
      uploadError,
      unrecognized,
      doubtfulRows,
      isLoadingDoubtful: doubtful.isLoading,
      isDoubtfulError: doubtful.isError,
      hasMoreDoubtful: doubtful.isSuccess && latest?.counts.doubtful > countUnresolved(doubtfulRows),
      isFetchingMoreDoubtful: doubtful.isFetchingNextPage,
      isConfirming,
      isCancelOpen,
      isCancelling,
      isOnboarding,
      // El onboarding conserva el destino con el que se entró en él.
      onboardingLinkState: { from: location.state?.from },
    },
    actions: {
      selectService,
      uploadFile: (file) => upload({ file }),
      submitColumns,
      discardFile,
      changeScale,
      chooseCandidate,
      loadMoreDoubtful: () => doubtful.fetchNextPage(),
      confirm: () => confirmImport(latest.id),
      openCancel: () => setIsCancelOpen(true),
      closeCancel: () => setIsCancelOpen(false),
      cancel: () => cancelImport(latest.id, { onSettled: () => setIsCancelOpen(false) }),
      startAgain: () => setFollowedId(null),
    },
    refs: { headingRef },
  };
};
