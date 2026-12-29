import { Link } from 'react-router-dom';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from './ItemPlaceholder.jsx';
import ScoreStamp from './ScoreStamp.jsx';
import AttributeChips from './AttributeChips.jsx';
import AddToListButton from '../lists/AddToListButton.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { useTransitionLink } from '../../hooks/useTransitionLink.js';
import { useRememberItemPreview } from './useItemQueries.js';
import { useItemPrefetchIntent } from './useItemPrefetchIntent.js';
import { buildItemUrl } from '../../lib/search.js';
import { formatSearchedPerson } from '../people/people.js';
import { formatScore } from '../../lib/formatters.js';

// A partir de la octava, las tarjetas suben a la vez para no hacer esperar.
const MAX_CASCADE_STEP = 7;

/** El póster y el título de la tarjeta. */
const ItemCardBody = ({ item, imagePriority, posterStyle }) => {
  // Solo la miniatura, sin `srcset`: en un móvil de alta densidad la tarjeta pide entre 410 y 480 px y `thumb` mide
  // 400, así que el navegador bajaría una variante mayor. Incluso con una de 800 px, la portada en móvil pasaría de 568
  // a 1.818 kB de imágenes, y `thumb` ya da más del 80 % de la densidad que pide.
  const imagePath = item.images?.[0]?.variants?.thumb;

  return (
    <>
      <span
        data-card-poster
        className="block aspect-poster overflow-hidden rounded-md border border-line bg-surface transition duration-250 ease-soft motion-safe:group-hover:-translate-y-1 group-hover:shadow-glow"
        style={posterStyle}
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
              category={item.category}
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

/** Enlace de la tarjeta a su ficha. Es un enlace real para el teclado, la pestaña nueva y los buscadores. */
const ItemCardLink = ({ item, url, imagePriority }) => {
  const rememberItemPreview = useRememberItemPreview();
  // La ficha arranca con lo que ya tiene la tarjeta (póster y nombre) mientras llega el resto.
  const { linkProps, imageStyle } = useTransitionLink(url, () => rememberItemPreview(item));
  // Con intención de abrirla, la ficha y su imagen grande se piden antes del clic.
  const prefetchHandlers = useItemPrefetchIntent(item);

  return (
    <Link
      {...linkProps}
      {...prefetchHandlers}
      className={`group block rounded-md ${FOCUS_RING}`}
    >
      <ItemCardBody item={item} imagePriority={imagePriority} posterStyle={imageStyle} />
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
      {item.searched_person && (
        <p className="mb-1 wrap-break-word text-caption text-ink-muted">{formatSearchedPerson(item.searched_person)}</p>
      )}
      <AttributeChips variant="card" category={item.category} schema={item.category?.attribute_schema} attributes={item.attributes} />
      <div className="mt-2 flex items-center justify-between gap-2">
        <ScoreStamp score={formatScore(item.rating_avg)} />
        <AddToListButton item={item} />
      </div>
    </article>
  );
};

export default ItemCard;
