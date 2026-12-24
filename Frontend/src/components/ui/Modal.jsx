import {Fragment, useEffect, useId, useLayoutEffect, useRef, useState} from 'react';
import clsx from 'clsx';
import {X} from 'lucide-react';
import Button from './Button.jsx';

// Diálogo modal sobre `<dialog>` abierto con `showModal()`: el navegador deja la página inerte, contiene el foco,
// cierra con Escape (y con el gesto atrás) y devuelve el foco a quien lo abrió. `closedby="any"` añade el clic
// fuera donde existe (sin él solo se pierde ese gesto). El estado `isOpen` manda: Escape y el clic fuera pasan
// por `cancel`, que no deja al navegador cerrarlo y le pide el cierre a `onClose`.
const Modal = ({
  isOpen, onClose, title, children, footer, returnFocusRef,
  isBusy = false, error = null, describeContent = false, isWide = false, onKeyDown,
}) => {
  const dialogRef = useRef(null);
  const titleId = useId();
  const bodyId = useId();
  // El contenido se monta con el diálogo ya abierto, para que el `autoFocus` de dentro encuentre visible su
  // elemento, y se desmonta al acabar la animación de salida, como antes de abrirlo.
  const [isContentMounted, setIsContentMounted] = useState(false);
  // Sirve de `key` del contenido: si se reabre durante la salida, también se monta de nuevo, sin el estado de antes.
  const [openCount, setOpenCount] = useState(0);
  // Lo último que se pintó abierto. Quien lo usa suele vaciar sus datos al cerrar (o cambiar de paso): durante
  // la animación de salida se sigue pintando esto, para que el diálogo no se quede vacío ni cambie de texto.
  const lastOpenRef = useRef(null);
  if (isOpen) lastOpenRef.current = {title, children, footer, error};
  const shown = isOpen || !lastOpenRef.current ? {title, children, footer, error} : lastOpenRef.current;

  useLayoutEffect(() => {
    if (!isOpen) return undefined;

    const dialog = dialogRef.current;
    if (!dialog.open) dialog.showModal();
    setIsContentMounted(true);
    setOpenCount((count) => count + 1);

    // También al desmontarse abierto: se cierra antes de salir del DOM para que el navegador devuelva el foco.
    return () => {
      dialog.close();
      // El disparador puede haber desaparecido (una opción de un menú ya cerrado): el foco va a `returnFocusRef`.
      const target = returnFocusRef?.current;
      if (target?.isConnected) target.focus();
    };
    // `returnFocusRef` es un ref estable: no debe reabrir el diálogo.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isOpen]);

  useEffect(() => {
    if (isOpen || !isContentMounted) return undefined;

    let isCurrent = true;
    const animations = dialogRef.current.getAnimations();
    Promise.allSettled(animations.map((animation) => animation.finished)).then(() => {
      if (isCurrent) setIsContentMounted(false);
    });
    return () => {
      isCurrent = false;
    };
  }, [isOpen, isContentMounted]);

  useEffect(() => {
    if (!isOpen || isBusy) return;

    // Un botón que se desactiva mientras se envía pierde el foco (se va a `<body>`): al terminar, vuelve al
    // diálogo para que un lector de pantalla no se quede fuera de él.
    const dialog = dialogRef.current;
    if (!dialog.contains(document.activeElement)) dialog.focus();
  }, [isOpen, isBusy]);

  // Mientras se envía, ni Escape ni el fondo ni la X cierran: la acción seguiría en curso y no se vería su resultado.
  const handleCancel = (event) => {
    event.preventDefault();
    if (!isBusy) onClose();
  };

  // Un segundo Escape sin interacción entre medias no se puede cancelar y el navegador cierra el diálogo por su
  // cuenta. Si `isOpen` sigue a `true`, el cierre no lo ha pedido el estado: se avisa a `onClose` o, mientras se
  // envía, se vuelve a abrir. `close` llega en una tarea aparte: si para entonces el diálogo vuelve a estar
  // abierto (StrictMode monta, desmonta y vuelve a montar: `showModal()`, `close()`, `showModal()`), se ignora.
  const handleClose = () => {
    if (!isOpen || dialogRef.current?.open) return;
    if (isBusy) dialogRef.current.showModal();
    else onClose();
  };

  // Evita que el Escape llegue a oyentes globales de la página (p. ej. "volver" en /votar). No impide el cierre:
  // eso lo haría `preventDefault()`.
  const handleKeyDown = (event) => {
    if (event.key === 'Escape') event.stopPropagation();
    onKeyDown?.(event);
  };

  return (
    <dialog
      ref={dialogRef}
      closedby="any"
      aria-labelledby={shown.title ? titleId : undefined}
      aria-describedby={describeContent ? bodyId : undefined}
      aria-busy={isBusy || undefined}
      tabIndex={-1}
      onCancel={handleCancel}
      onClose={handleClose}
      onKeyDown={handleKeyDown}
      className={clsx(
        'modal max-h-modal w-full flex-col overflow-hidden rounded-lg border border-line bg-surface p-0 text-ink shadow-raised backdrop:bg-ink/40 focus:outline-hidden open:flex dark:backdrop:bg-canvas/80',
        isWide ? 'max-w-modal-wide' : 'max-w-modal',
      )}
    >
      <div className="flex shrink-0 items-center justify-between gap-4 border-b border-line px-6 py-4">
        <h1 id={titleId} className="font-display text-h3 text-ink">{shown.title}</h1>
        <Button
          onClick={onClose}
          disabled={isBusy}
          variant="ghost"
          icon={X}
          aria-label="Cerrar modal"
          className="w-11 px-0"
        />
      </div>

      {isContentMounted && (
        <Fragment key={openCount}>
          <div id={bodyId} className="min-h-0 overflow-y-auto p-6">
            {shown.children}
          </div>

          {shown.error && (
            <p role="alert" className="shrink-0 border-t border-line px-6 py-3 text-small font-semibold text-danger">
              {shown.error}
            </p>
          )}

          {shown.footer && (
            <div className="shrink-0 flex-wrap bg-canvas px-6 py-4 flex items-center justify-end gap-3 border-t border-line">
              {shown.footer}
            </div>
          )}
        </Fragment>
      )}
    </dialog>
  );
};

export default Modal;
