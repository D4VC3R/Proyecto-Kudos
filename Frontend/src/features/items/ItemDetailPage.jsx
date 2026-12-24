import {useState} from 'react';
import clsx from 'clsx';
import {AlertTriangle} from 'lucide-react';
// Componentes
import FeedbackState from "../../components/ui/FeedbackState.jsx";
import ItemDetailColumn from './ItemDetailColumn.jsx';
import ItemDetailPoster from './ItemDetailPoster.jsx';
import ItemDetailColumnSkeleton from './ItemDetailColumnSkeleton.jsx';
import ItemGallery from './ItemGallery.jsx';
import ItemAttribution from './ItemAttribution.jsx';
import ItemRowSection from './ItemRowSection.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import {hasAttribution} from './attribution.js';
import {getRelatedRows} from './relations.js';
// Hooks
import {useParams, useNavigate, useLocation, useViewTransitionState, Link} from 'react-router-dom';
import {useItem, useItemRelations, useSimilarItems} from './useItemQueries';

const CRUMB_LINK = 'rounded-sm underline-offset-3 hover:text-ink hover:underline';

const ItemDetailPage = () => {
  const {itemId} = useParams();
  const navigate = useNavigate();
  const {pathname} = useLocation();

  // Desde una tarjeta, `item` es primero el del listado (`isPlaceholderData`): el póster y el nombre salen ya.
  const {data: item, isLoading, isError, error, isPlaceholderData} = useItem(itemId, {preview: true});
  const {data: similarItems, isFetched: isSimilarFetched} = useSimilarItems(itemId);
  const {data: relations, isFetched: isRelationsFetched} = useItemRelations(itemId);
  const relatedRows = getRelatedRows({categorySlug: item?.category?.slug, relations, similarItems});
  const isNotFound = error?.status === 404;
  // Si se llega con la transición del póster (la de una tarjeta, que abre el router), la entrada ya está animada: el
  // fundido de la página la retrasaría.
  const arrivedWithTransition = useViewTransitionState(pathname);
  const [fadeIn] = useState(!arrivedWithTransition);

  // Toda la ventana en cualquier estado (carga, error o ficha): el pie no entra en la primera pantalla al cambiar.
  return (
    <div className={fadeIn ? 'animate-fade-in min-h-loading pb-6' : 'min-h-loading pb-6'}>
      {item && (
        <nav aria-label="Migas de pan" className="mb-5 text-small text-ink-muted">
          <ol className="flex flex-wrap items-center gap-x-2 gap-y-1">
            <li>
              <Link to="/" className={`${CRUMB_LINK} ${FOCUS_RING}`}>Inicio</Link>
            </li>
            <li aria-hidden="true">/</li>
            {item.category?.slug && (
              <>
                <li>
                  <Link to={`/${item.category.slug}`} className={`${CRUMB_LINK} ${FOCUS_RING}`}>{item.category.name}</Link>
                </li>
                <li aria-hidden="true">/</li>
              </>
            )}
            <li aria-current="page" className="text-ink">{item.name}</li>
          </ol>
        </nav>
      )}
      {isLoading ? (<div className="flex min-h-state items-center justify-center">
        <FeedbackState
          title="Cargando detalles"
          description="Estamos preparando la información del ítem."
          isLoading
        />
      </div>) : (isError || !item) ? (
        <div className="flex min-h-state items-center justify-center">
          <FeedbackState
            icon={AlertTriangle}
            title={isNotFound ? 'Ítem no encontrado' : 'No se ha podido cargar el ítem'}
            description={isNotFound ? 'Este ítem no existe o ya no está disponible.' : 'Inténtalo de nuevo en unos segundos.'}
            actionText="Volver"
            onAction={() => navigate(-1)}
          />
        </div>
      ) : (
        <>
          <div className="grid gap-6 lg:grid-cols-detail lg:items-start lg:gap-14">
            {/* Se queda fijo mientras se desplaza el texto. */}
            <div className={clsx('flex min-w-0 flex-col gap-4 lg:sticky', item.has_gallery ? 'lg:top-sticky-gallery' : 'lg:top-sticky-offset')}>
              <ItemDetailPoster key={`poster-${item.id}`} item={item} preview={isPlaceholderData}/>
              <ItemGallery key={`gallery-${item.id}`} item={item} preview={isPlaceholderData}/>
            </div>
            {isPlaceholderData ? (
              <ItemDetailColumnSkeleton key={`detail-${item.id}`} item={item}/>
            ) : (
              <ItemDetailColumn key={`detail-${item.id}`} item={item}/>
            )}
          </div>
          {/* Lo que sigue sale de una vez, cuando han respondido (o fallado) las dos consultas: la que llegase tarde
              empujaría lo que ya se está viendo. Con `isPending` se quitaría al votar: una consulta fallida que se vuelve a
              pedir está otra vez pendiente. */}
          {isSimilarFetched && isRelationsFetched && (
            <>
              {relatedRows.length > 0 && (
                <div key={`related-${item.id}`} className="mt-12 flex flex-col gap-12">
                  {relatedRows.map((row) => <ItemRowSection key={row.id} {...row}/>)}
                </div>
              )}
              {hasAttribution(item.attribution) && (
                <div className="mt-8 border-t border-line pt-3">
                  <ItemAttribution attribution={item.attribution}/>
                </div>
              )}
            </>
          )}
        </>
      )}
    </div>
  );
};

export default ItemDetailPage;
