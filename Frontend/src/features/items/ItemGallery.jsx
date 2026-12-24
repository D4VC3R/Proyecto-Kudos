import { useState } from 'react';
import clsx from 'clsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import GalleryViewer from './GalleryViewer.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';

// En el móvil sangra hasta el borde de la pantalla, como `ItemRow`; en escritorio cabe en la columna del póster. El
// relleno deja sitio al anillo de foco, que la fila recortaría.
const TRACK = 'scroll-track -mx-4 mt-2 grid snap-x snap-mandatory auto-cols-row grid-flow-col gap-3 overflow-x-auto scroll-px-4 px-4 pb-2.5 pt-1 md:-mx-6 md:auto-cols-row-md md:scroll-px-6 md:px-6 lg:-mx-1 lg:auto-cols-row lg:scroll-px-1 lg:px-1';

const getAlt = (name, index, total) => `${name}, imagen ${index + 1} de ${total}`;

// Miniaturas de la ficha, enlazadas desde el CDN de la fuente. Con `preview` (el ítem es aún el de la tarjeta) la fila
// solo guarda su sitio: en el móvil va encima del texto y, si llegara después, lo empujaría.
const ItemGallery = ({ item, preview = false }) => {
  // Se distinguen por la URL de la miniatura y no por la posición, que cambia al quitar las que no cargan.
  const [failed, setFailed] = useState(() => new Set());
  const [current, setCurrent] = useState(null);
  const [isOpen, setIsOpen] = useState(false);

  const images = (item.gallery ?? []).filter(({ thumb }) => !failed.has(thumb));
  if (preview ? !item.has_gallery : images.length === 0) return null;

  const currentIndex = Math.max(0, images.findIndex(({ thumb }) => thumb === current));
  const move = (step) => setCurrent(images[(currentIndex + step + images.length) % images.length].thumb);

  const handleOpen = (thumb) => {
    setCurrent(thumb);
    setIsOpen(true);
  };
  const handleError = (thumb) => {
    if (thumb === current) move(1);
    setFailed((prev) => new Set(prev).add(thumb));
  };

  return (
    <section aria-labelledby="item-gallery" className="min-w-0">
      <h2 id="item-gallery" className="font-display text-h3 text-ink">Imágenes</h2>
      <ul className={TRACK}>
        {preview ? [0, 1, 2].map((slot) => (
          <li key={slot}><Skeleton className="aspect-video" /></li>
        )) : images.map(({ thumb }, index) => (
          <li key={thumb} className="snap-start">
            <button
              type="button"
              onClick={() => handleOpen(thumb)}
              aria-haspopup="dialog"
              className={clsx('block aspect-video w-full overflow-hidden rounded-md border border-line bg-line transition-colors hover:border-ink', FOCUS_RING)}
            >
              <img
                src={thumb}
                alt={getAlt(item.name, index, images.length)}
                loading="lazy"
                decoding="async"
                onError={() => handleError(thumb)}
                className="h-full w-full object-cover"
              />
            </button>
          </li>
        ))}
      </ul>
      {images.length > 0 && (
        <GalleryViewer
          isOpen={isOpen}
          onClose={() => setIsOpen(false)}
          title={`Imágenes de ${item.name}`}
          image={images[currentIndex]}
          alt={getAlt(item.name, currentIndex, images.length)}
          position={currentIndex + 1}
          total={images.length}
          onMove={move}
          onError={handleError}
        />
      )}
    </section>
  );
};

export default ItemGallery;
