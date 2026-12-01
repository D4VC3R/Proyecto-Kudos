import React, {useId} from 'react';
import {AnimatePresence} from 'framer-motion';
import {RemoveScroll} from 'react-remove-scroll';
import {X} from 'lucide-react';
import Button from './Button.jsx';
import Fade from '../animations/Fade.jsx';
import ModalTransition from '../animations/ModalTransition.jsx';
import {useDialogFocus} from '../../hooks/common/useDialogFocus.js';

const Modal = ({
  isOpen, onClose, title, children, footer, returnFocusRef,
  isBusy = false, error = null, describeContent = false,
}) => {
  const titleId = useId();
  const bodyId = useId();

  // Mientras se envía, ni Escape ni el fondo ni la X cierran: la acción seguiría en curso y no se vería su resultado.
  const requestClose = () => {
    if (!isBusy) onClose();
  };

  const {dialogRef, handleKeyDown} = useDialogFocus({isOpen, onClose: requestClose, returnFocusRef, isBusy});

  return (
    <AnimatePresence>
      {isOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">

          <Fade
            onClick={requestClose}
            className="absolute inset-0 bg-ink/40 backdrop-blur-sm dark:bg-canvas/80"
          />

          <RemoveScroll className="relative flex max-h-full w-full max-w-lg flex-col">
            <ModalTransition
              className="flex min-h-0 flex-col overflow-hidden rounded-lg border border-line bg-surface shadow-raised"
            >
              <div
                ref={dialogRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={title ? titleId : undefined}
                aria-describedby={describeContent ? bodyId : undefined}
                aria-busy={isBusy || undefined}
                tabIndex={-1}
                onKeyDown={handleKeyDown}
                className="flex min-h-0 flex-col focus:outline-none"
              >
                <div className="flex shrink-0 items-center justify-between gap-4 border-b border-line px-6 py-4">
                  <h3 id={titleId} className="font-display text-h3 text-ink">{title}</h3>
                  <Button
                    onClick={onClose}
                    disabled={isBusy}
                    variant="ghost"
                    icon={X}
                    aria-label="Cerrar modal"
                    className="w-11 px-0"
                  />
                </div>

                <div id={bodyId} className="min-h-0 overflow-y-auto p-6">
                  {children}
                </div>

                {error && (
                  <p role="alert" className="shrink-0 border-t border-line px-6 py-3 text-small font-semibold text-danger">
                    {error}
                  </p>
                )}

                {footer && (
                  <div className="shrink-0 flex-wrap bg-canvas px-6 py-4 flex items-center justify-end gap-3 border-t border-line">
                    {footer}
                  </div>
                )}
              </div>
            </ModalTransition>
          </RemoveScroll>

        </div>
      )}
    </AnimatePresence>
  );
};

export default Modal;