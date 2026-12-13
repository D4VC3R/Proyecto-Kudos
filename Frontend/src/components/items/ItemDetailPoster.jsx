import React, { useState } from 'react';
import StorageImage from '../ui/StorageImage.jsx';
import ItemPlaceholder from '../ui/ItemPlaceholder.jsx';
import ItemImageCredit from './ItemImageCredit.jsx';
import { getCommonsImageCredit } from '../../lib/attribution.js';
import { getStorageUrl } from '../../lib/formatters.js';
import { buildItemSrcSet, POSTER_IMAGE_SIZES } from '../../lib/imageSources.js';
import { isImagePreloaded } from '../../lib/imagePreload.js';
import { useLocation, useViewTransitionState } from 'react-router-dom';

const IMAGE_CLASS = 'h-full w-full object-cover';

// Póster de la ficha: se queda fijo mientras se desplaza el texto y nunca se amplía por encima de su tamaño natural.
// `preview` indica que el ítem es todavía el de la tarjeta, mientras llega la ficha completa.
const ItemDetailPoster = ({ item, showCredit = true, preview = false }) => {
  const image = item.images?.[0];
  const variants = image?.variants ?? {};
  // La imagen de la ficha y, si no hay `banner`, la miniatura. Con `srcset`, el navegador elige entre las dos según el
  // ancho del póster y la densidad de la pantalla.
  const main = variants.banner || variants.thumb || null;
  const srcSet = buildItemSrcSet(image, getStorageUrl);

  // La transición del póster la abre el router al ir desde una tarjeta (`<Link viewTransition>`). Un póster que se
  // monta durante ella es el de la ficha nueva, y el que ya estaba es el de la anterior: desde Similares habría dos
  // `poster` y no habría transición, así que el que se va pierde el nombre.
  const { pathname } = useLocation();
  const isTransitioning = useViewTransitionState(pathname);
  // Al montarse: decide la miniatura de debajo y su decodificación, que no cambian después.
  const [arrivedWithTransition] = useState(isTransitioning);
  // Solo mientras dura la transición con la que llegó: en la siguiente (a otra ficha desde Similares), es el que se va.
  const [inArrivalTransition, setInArrivalTransition] = useState(isTransitioning);
  if (inArrivalTransition && !isTransitioning) setInArrivalTransition(false);
  const leaving = isTransitioning && !inArrivalTransition;

  // Si el póster se monta con el ítem de la tarjeta (o con la transición del póster, que lo captura al montarse), lo
  // que pintaba la tarjeta ya está descargado: se queda debajo y la imagen de la ficha se pinta encima cuando carga,
  // porque quitarla antes dejaría el póster vacío un instante. No hace falta si la imagen de la ficha ya está
  // precargada, y en una ficha a la que no se llega desde una tarjeta costaría una descarga más. Solo vale para ese
  // ítem: en /votar el póster no se vuelve a montar al pasar al siguiente.
  const [mounted] = useState(() => {
    const fromCard = preview || arrivedWithTransition;
    const mainPending = !variants.banner || (fromCard && !isImagePreloaded(getStorageUrl(variants.banner)));
    return { id: item.id, thumb: mainPending ? variants.thumb ?? null : null };
  });
  const underlay = mounted.id === item.id ? mounted.thumb : null;
  const [loaded, setLoaded] = useState(() => new Set());
  const [failed, setFailed] = useState(() => new Set());
  const markLoaded = (src) => setLoaded((prev) => new Set(prev).add(src));
  const markFailed = (src) => setFailed((prev) => new Set(prev).add(src));

  // La de debajo es la miniatura de la tarjeta, tal cual: sin `srcset`, como allí.
  const layers = [
    underlay && { src: underlay },
    main && { src: main, srcSet, sizes: POSTER_IMAGE_SIZES },
  ].filter((layer, index, all) => layer && !failed.has(layer.src) && all.findIndex((other) => other?.src === layer.src) === index);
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
        style={{ aspectRatio, maxWidth, viewTransitionName: leaving ? 'none' : undefined }}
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
          layers.map(({ src, srcSet: layerSrcSet, sizes }, index) => {
            const isTop = index === layers.length - 1;
            // La de encima no se ve hasta que carga entera, para que no se dibuje a trozos sobre la de debajo.
            const overlayClass = index > 0
              ? `absolute inset-0 transition-opacity duration-250 ease-soft ${loaded.has(src) ? 'opacity-100' : 'opacity-0'}`
              : '';
            return (
              <StorageImage
                key={src}
                src={src}
                srcSet={layerSrcSet}
                sizes={sizes}
                alt={isTop ? item.name || 'Imagen del ítem' : ''}
                loading="eager"
                // La de debajo, al llegar con la transición, se decodifica antes de pintar: si no, la captura de
                // "después" podría tomarse con el póster vacío. Ya está descargada (la de la tarjeta o la precargada).
                decoding={arrivedWithTransition && index === 0 ? 'sync' : 'async'}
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
