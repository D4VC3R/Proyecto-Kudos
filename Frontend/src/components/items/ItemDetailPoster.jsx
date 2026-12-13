import React, { useState } from 'react';
import StorageImage from '../ui/StorageImage.jsx';
import ItemPlaceholder from '../ui/ItemPlaceholder.jsx';
import ItemImageCredit from './ItemImageCredit.jsx';
import { getCommonsImageCredit } from '../../lib/attribution.js';
import { getStorageUrl } from '../../lib/formatters.js';
import { isImagePreloaded } from '../../lib/imagePreload.js';
import { isPosterTransitionActive } from '../../hooks/common/posterTransition.js';

const IMAGE_CLASS = 'h-full w-full object-cover';

// Póster de la ficha: se queda fijo mientras se desplaza el texto y nunca se amplía por encima de su tamaño natural.
const ItemDetailPoster = ({ item, showCredit = true }) => {
  const image = item.images?.[0];
  const variants = image?.variants ?? {};
  // La imagen grande de la ficha y, si no existe, la miniatura.
  const main = variants.banner || variants.thumb || null;

  // Si el póster se monta con el ítem de la tarjeta (solo trae la miniatura, ya descargada), esa miniatura se queda
  // debajo y la imagen grande se pinta encima cuando carga: quitarla antes dejaría el póster vacío un instante. Lo
  // mismo si la ficha completa ya estaba precargada pero su imagen grande no, y se llega con la transición del póster,
  // que la captura al montarse. Solo vale para ese ítem: en /votar el póster no se vuelve a montar al pasar al
  // siguiente.
  const [mounted] = useState(() => {
    const bannerPending = !variants.banner
      || (isPosterTransitionActive() && !isImagePreloaded(getStorageUrl(variants.banner)));
    return { id: item.id, thumb: bannerPending ? variants.thumb ?? null : null };
  });
  const underlay = mounted.id === item.id ? mounted.thumb : null;
  const [loaded, setLoaded] = useState(() => new Set());
  const [failed, setFailed] = useState(() => new Set());
  const markLoaded = (src) => setLoaded((prev) => new Set(prev).add(src));
  const markFailed = (src) => setFailed((prev) => new Set(prev).add(src));

  const layers = [underlay, main].filter((src, index, all) => src && all.indexOf(src) === index && !failed.has(src));
  const showPlaceholder = layers.length === 0;

  // La proporción de la imagen (2/3 si no se conoce) hace que se vea entera; el ancho natural evita ampliarla.
  const aspectRatio = image?.meta?.aspect_ratio || '2 / 3';
  const width = image?.meta?.width;
  const maxWidth = typeof width === 'number' && width > 0 ? `${width}px` : undefined;

  return (
    <figure className="mx-auto w-full max-w-64 lg:sticky lg:top-sticky-offset lg:max-w-none">
      <div
        data-detail-poster
        className="relative mx-auto overflow-hidden rounded-md border border-line bg-surface"
        style={{ aspectRatio, maxWidth }}
      >
        {showPlaceholder ? (
          <ItemPlaceholder
            name={item.name}
            categorySlug={item.category?.slug}
            categoryIcon={item.category?.icon}
            variant="banner"
            decorative
            className="h-full w-full"
          />
        ) : (
          layers.map((src, index) => {
            const isTop = index === layers.length - 1;
            // La de encima no se ve hasta que carga entera, para que no se dibuje a trozos sobre la de debajo.
            const overlayClass = index > 0
              ? `absolute inset-0 transition-opacity duration-250 ease-soft ${loaded.has(src) ? 'opacity-100' : 'opacity-0'}`
              : '';
            return (
              <StorageImage
                key={src}
                src={src}
                alt={isTop ? item.name || 'Imagen del ítem' : ''}
                loading="eager"
                // Es el LCP de la ficha. La de debajo es la miniatura de la tarjeta, que ya está en la caché.
                fetchPriority={isTop ? 'high' : undefined}
                className={`${IMAGE_CLASS} ${overlayClass}`}
                onLoad={() => markLoaded(src)}
                onError={() => markFailed(src)}
              />
            );
          })
        )}
      </div>
      {showCredit && !showPlaceholder && getCommonsImageCredit(image) && (
        <figcaption className="mt-2">
          <ItemImageCredit image={image} />
        </figcaption>
      )}
    </figure>
  );
};

export default ItemDetailPoster;
