import { useCallback, useState } from 'react';

/**
 * Estado de una página con varios modales: cuál está abierto (`modalType`), con qué datos (`modalData`) y el error de su
 * acción (`modalError`; `handleModalError` es un `onError` listo para la mutación). Al cerrar, tipo y datos se
 * quedan como estaban hasta la siguiente apertura: `Modal` ya sigue pintando lo último durante la salida.
 */
export const useModal = () => {
  const [isOpen, setIsOpen] = useState(false);
  const [modalType, setModalType] = useState(null);
  const [modalData, setModalData] = useState(null);
  const [modalError, setModalError] = useState(null);

  const openModal = useCallback((type = null, data = null) => {
    setModalType(type);
    setModalData(data);
    setModalError(null);
    setIsOpen(true);
  }, []);

  const closeModal = useCallback(() => setIsOpen(false), []);

  // El `Modal` se abre con `showModal()`: el toast queda detrás del fondo, en una zona inerte, donde no se ve
  // bien y un lector de pantalla puede no anunciarlo; por eso el error se repite dentro.
  const handleModalError = useCallback(
    (error) => setModalError(error?.message || 'No se ha podido completar la acción.'),
    [],
  );

  return {
    isOpen,
    modalType,
    modalData,
    openModal,
    closeModal,
    modalError,
    setModalError,
    handleModalError
  };
};

