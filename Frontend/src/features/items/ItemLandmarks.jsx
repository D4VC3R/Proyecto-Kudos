import { useState } from 'react';
import clsx from 'clsx';
import PageSection from '../../components/ui/PageSection.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import GalleryViewer from './GalleryViewer.jsx';
import RowArrows from './RowArrows.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { useScrollRow } from '../../hooks/useScrollRow.js';
import { GALLERY_TRACK } from './galleryStyles.js';
import { isCountry } from './places.js';

// Los lugares de interés de un destino, con el visor de la galería. Al contrario que en `ItemGallery`, el lugar cuya foto
// no carga sigue en la fila y en el visor, con el respaldo: su nombre y sus enlaces valen sin ella.
const ItemLandmarks = ({ item }) => {
  const { name: itemName, attributes, landmarks } = item;
  const { ref, ...arrows } = useScrollRow(landmarks.length);
  const [current, setCurrent] = useState(0);
  const [isOpen, setIsOpen] = useState(false);

  // De los países solo llegan lugares que son Patrimonio de la Humanidad: lo dice el título y no se repite en cada uno.
  const ofCountry = isCountry(attributes);
  const title = ofCountry ? 'Patrimonio de la Humanidad' : 'Lugares de interés';
  const landmark = landmarks[current];

  const handleOpen = (index) => {
    setCurrent(index);
    setIsOpen(true);
  };

  return (
    <PageSection id="item-landmarks" title={title} tools={<RowArrows controls="item-landmarks-row" {...arrows} />}>
      <ul id="item-landmarks-row" ref={ref} className={GALLERY_TRACK}>
        {landmarks.map(({ name, image_url: imageUrl, is_world_heritage: isWorldHeritage }, index) => (
          <li key={index} className="min-w-0 snap-start">
            <button
              type="button"
              onClick={() => handleOpen(index)}
              aria-haspopup="dialog"
              className={clsx('group block w-full rounded-md text-left', FOCUS_RING)}
            >
              <StorageImage
                src={imageUrl}
                alt=""
                className="aspect-video w-full rounded-md border border-line bg-line transition-colors group-hover:border-ink"
              />
              <span className="mt-2 block wrap-break-word text-small font-semibold text-ink">{name}</span>
              {!ofCountry && isWorldHeritage && (
                <span className="mt-0.5 block text-caption text-ink-muted">Patrimonio de la Humanidad</span>
              )}
            </button>
          </li>
        ))}
      </ul>
      <GalleryViewer
        isOpen={isOpen}
        onClose={() => setIsOpen(false)}
        title={`${title} de ${itemName}`}
        image={{ ...landmark, title: landmark.name, large: landmark.image_url }}
        alt={landmark.name}
        position={current + 1}
        total={landmarks.length}
        onMove={(step) => setCurrent((current + step + landmarks.length) % landmarks.length)}
      />
    </PageSection>
  );
};

export default ItemLandmarks;
