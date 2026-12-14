import React, { useState } from 'react';
import { Link, useViewTransitionState } from 'react-router-dom';
import StorageImage from '../ui/StorageImage.jsx';
import ItemPlaceholder from '../ui/ItemPlaceholder.jsx';
import ScoreStamp from '../ui/ScoreStamp.jsx';
import AttributeChips from './AttributeChips.jsx';
import AddToListButton from '../lists/AddToListButton.jsx';
import { FOCUS_RING } from '../layout/headerStyles.js';
import { useReducedMotion } from '../../hooks/common/useReducedMotion.js';
import { useRememberItemPreview } from '../../hooks/items/useItemQueries.js';
import { useItemPrefetchIntent } from '../../hooks/items/useItemPrefetchIntent.js';
import { buildItemUrl } from '../../lib/search.js';
import { formatScore } from '../../lib/formatters.js';

// A partir de la octava, las tarjetas suben a la vez para no hacer esperar.
const MAX_CASCADE_STEP = 7;

/** El póster y el título de la tarjeta. `posterName` es el `view-transition-name` del póster (ver `ItemCardLink`). */
const ItemCardBody = ({ item, imagePriority, posterName }) => {
  // Solo la miniatura, sin `srcset`: en un móvil de alta densidad la tarjeta pide entre 410 y 480 px y `thumb` mide
  // 400, así que el navegador bajaría una variante mayor. Incluso con una de 800 px, la portada en móvil pasaría de 568
  // a 1.818 kB de imágenes, y `thumb` ya da más del 80 % de la densidad que pide.
  const imagePath = item.images?.[0]?.variants?.thumb;

  return (
    <>
      <span
        data-card-poster
        className="block aspect-poster overflow-hidden rounded-md border border-line bg-surface transition duration-250 ease-soft motion-safe:group-hover:-translate-y-1 group-hover:shadow-glow"
        style={posterName ? { viewTransitionName: posterName } : undefined}
      >
        <StorageImage
          src={imagePath}
          alt=""
          width={400}
          height={600}
          loading={imagePriority === 'lazy' ? 'lazy' : 'eager'}
          fetchPriority={imagePriority === 'high' ? 'high' : undefined}
          className="h-full w-full object-cover"
          fallback={
            <ItemPlaceholder
              name={item.name}
              categorySlug={item.category?.slug}
              categoryIcon={item.category?.icon}
              variant="card"
              decorative
              className="h-full w-full"
            />
          }
        />
      </span>
      <span className="mb-1 mt-2.5 line-clamp-2 text-small font-semibold leading-snug text-ink underline-offset-3 group-hover:underline">
        {item.name}
      </span>
    </>
  );
};

const isPlainClick = (event) => event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;

/**
 * Enlace de la tarjeta a su ficha. Es un enlace real para el teclado, la pestaña nueva y los buscadores. Con
 * `viewTransition`, el router abre una transición de vista al cambiar de página (sin soporte, navega sin ella; con
 * movimiento reducido no se pide), y el póster pulsado viaja hasta el de la ficha (`[data-detail-poster]`, que se
 * llama igual). Solo lo lleva el de la tarjeta pulsada (`opening`) mientras dura la transición: dos elementos con el
 * mismo nombre anulan la transición, y el mismo ítem puede tener otra tarjeta en la página.
 */
const ItemCardLink = ({ item, url, imagePriority }) => {
  const reduceMotion = useReducedMotion();
  const rememberItemPreview = useRememberItemPreview();
  // Con intención de abrirla, la ficha y su imagen grande se piden antes del clic.
  const prefetchHandlers = useItemPrefetchIntent(item);
  const [opening, setOpening] = useState(false);
  const isTransitioning = useViewTransitionState(url);

  // La ficha arranca con lo que ya tiene la tarjeta (póster y nombre) mientras llega el resto.
  const openItem = (event) => {
    rememberItemPreview(item);
    if (isPlainClick(event)) setOpening(true);
  };

  return (
    <Link
      to={url}
      viewTransition={!reduceMotion}
      onClick={openItem}
      {...prefetchHandlers}
      className={`group block rounded-md ${FOCUS_RING}`}
    >
      <ItemCardBody item={item} imagePriority={imagePriority} posterName={opening && isTransitioning ? 'poster' : undefined} />
    </Link>
  );
};

// `imagePriority` ('lazy', 'eager' o 'high') sale de `getCardImagePriority`: solo la primera fila de la página la cambia.
const ItemCard = ({ item, index = 0, imagePriority = 'lazy' }) => {
  // Sin categoría no hay URL.
  const url = buildItemUrl(item);

  return (
    <article data-item-card className="relative min-w-0 motion-safe:animate-rise" style={{ '--i': Math.min(index, MAX_CASCADE_STEP) }}>
      {url ? (
        <ItemCardLink item={item} url={url} imagePriority={imagePriority} />
      ) : (
        <div><ItemCardBody item={item} imagePriority={imagePriority} /></div>
      )}
      <AttributeChips variant="card" category={item.category} schema={item.category?.attribute_schema} attributes={item.attributes} />
      <div className="mt-2 flex items-center justify-between gap-2">
        <ScoreStamp score={formatScore(item.vote_avg, item.vote_count)} />
        <AddToListButton item={item} />
      </div>
    </article>
  );
};

export default ItemCard;
