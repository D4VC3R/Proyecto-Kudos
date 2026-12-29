import { useRef, useSyncExternalStore } from 'react';
import clsx from 'clsx';
import { ChevronLeft, ChevronRight, Maximize, Minimize } from 'lucide-react';
import Modal from '../../components/ui/Modal.jsx';
import Button from '../../components/ui/Button.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import { SourceLink } from './ItemAttribution.jsx';
import ItemImageCredit from './ItemImageCredit.jsx';
import { getCommonsImageCredit } from './attribution.js';

const ARROW_STEPS = { ArrowLeft: -1, ArrowRight: 1 };

const subscribeToFullscreen = (onChange) => {
  document.addEventListener('fullscreenchange', onChange);
  return () => document.removeEventListener('fullscreenchange', onChange);
};

// Visor de la galería. Da la vuelta al llegar al final: un botón que se desactivara en el extremo perdería el foco.
// El pie sale si la imagen trae `title` o el crédito de Commons, con los mismos campos que las de `images`; los lugares
// de interés pueden traer además su artículo de Wikipedia. `actions` son botones sobre la imagen, junto a su crédito.
// A pantalla completa va el `figure` y no el diálogo, que la API no admite: por eso los botones están dentro de él y no
// en el `footer` del `Modal`.
const GalleryViewer = ({ isOpen, onClose, title, image, alt, position, total, onMove, onError, actions }) => {
  const credit = getCommonsImageCredit(image);
  const hasSeveral = total > 1;
  const figureRef = useRef(null);
  const isFullscreen = useSyncExternalStore(subscribeToFullscreen, () => Boolean(document.fullscreenElement));

  const handleKeyDown = (event) => {
    // Si el navegador deja llegar el Escape a la página, cerraría también el diálogo.
    if (event.key === 'Escape' && isFullscreen) {
      event.preventDefault();
      document.exitFullscreen();
      return;
    }
    const step = ARROW_STEPS[event.key];
    // Con un modificador es un atajo del navegador (Alt + ← vuelve atrás).
    if (!step || !hasSeveral || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    onMove(step);
  };

  return (
    <Modal isOpen={isOpen} onClose={onClose} title={title} isWide onKeyDown={handleKeyDown}>
      <figure ref={figureRef} className={clsx('flex flex-col gap-3', isFullscreen && 'bg-surface p-3')}>
        <div className={clsx('relative w-full overflow-hidden rounded-md bg-line', isFullscreen ? 'min-h-0 flex-1' : 'aspect-video max-h-viewer')}>
          {/* Con `key`, al cambiar no se queda a la vista la anterior mientras carga la nueva. */}
          <StorageImage
            key={image.large}
            src={image.large}
            alt={alt}
            onError={() => onError?.(image.thumb)}
            className="h-full w-full object-contain!"
          />
          {/* Safari en el iPhone solo pone a pantalla completa los vídeos. */}
          {document.fullscreenEnabled && (
            <Button
              variant="secondary"
              icon={isFullscreen ? Minimize : Maximize}
              onClick={() => (isFullscreen ? document.exitFullscreen() : figureRef.current.requestFullscreen())}
              aria-label={isFullscreen ? 'Salir de pantalla completa' : 'Ver a pantalla completa'}
              className="absolute top-2 right-2 w-11 px-0"
            />
          )}
        </div>
        {hasSeveral && (
          // En el móvil los tres no caben en una línea: la posición va encima de los botones.
          <div className="grid grid-cols-2 items-center gap-3 sm:flex sm:justify-between">
            <Button variant="secondary" icon={ChevronLeft} onClick={() => onMove(-1)} className="px-2 sm:px-4">Anterior</Button>
            <p role="status" className="order-first col-span-2 text-center text-small tabular-nums text-ink-muted sm:order-none">{position} de {total}</p>
            <Button variant="secondary" onClick={() => onMove(1)} className="px-2 sm:px-4">
              Siguiente
              <ChevronRight size={18} className="shrink-0" />
            </Button>
          </div>
        )}
        {(image.title || credit) && (
          <figcaption>
            {image.title && <p className="text-small font-semibold text-ink">{image.title}</p>}
            {credit && <ItemImageCredit credit={credit} />}
            {actions}
            {image.wikipedia_url && (
              <p className="mt-1 text-small"><SourceLink href={image.wikipedia_url}>Leer más en Wikipedia</SourceLink></p>
            )}
          </figcaption>
        )}
      </figure>
    </Modal>
  );
};

export default GalleryViewer;
