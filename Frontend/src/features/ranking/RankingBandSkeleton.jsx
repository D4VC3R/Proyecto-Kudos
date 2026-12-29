import clsx from 'clsx';
import Skeleton from '../../components/ui/Skeleton';
import PodiumSkeleton from './PodiumSkeleton.jsx';
import RankingCuriositiesSkeleton from './RankingCuriositiesSkeleton.jsx';
import { BAND_PADDING, CURIOSITIES_COLUMN } from './rankingStyles.js';

// Hueco de la primera página de un ranking: `RankingBand` con el podio, `rows` filas, la paginación y las curiosidades,
// con los mismos altos para que nada salte al cargar. `rowClassName`, `thumbClassName` y `figureClassName` son el margen,
// la imagen y la cifra de cada fila; `children`, lo que vaya sobre el podio. El filete es un `inset-ring` porque un borde
// le quitaría ancho y cambiaría de composición antes que el contenido.
const RankingBandSkeleton = ({ shape, rows, rowClassName, thumbClassName, figureClassName, children }) => (
  <div aria-hidden="true" className={clsx('rounded-md inset-ring inset-ring-line', BAND_PADDING)}>
    {children}
    <div className="@container"><PodiumSkeleton shape={shape} /></div>
    <div className="grid grid-cols-1 lg:grid-cols-ranking">
      <div className="@container">
        <ol>
          {Array.from({ length: rows }, (_, i) => (
            <li key={i} className={clsx('flex items-center gap-2.5 border-t border-line py-2.5 first:border-t-0 @md:gap-3.5', rowClassName)}>
              <Skeleton className="h-5 w-6 shrink-0" />
              <Skeleton className={clsx('shrink-0', thumbClassName)} />
              <Skeleton className="h-5 flex-1" />
              <Skeleton className={clsx('h-6 shrink-0', figureClassName)} />
            </li>
          ))}
        </ol>
        <div className="mt-6 flex flex-col gap-3 border-t border-line pt-4">
          <Skeleton className="h-5 w-28" />
          <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
            {/* Desde `sm` los botones llevan texto y el salto de página ya no cabe a su lado. */}
            <Skeleton className="h-11 w-48 sm:w-full" />
            <Skeleton className="h-11 w-60" />
          </div>
        </div>
      </div>
      <div className={clsx('@container mt-7', CURIOSITIES_COLUMN)}>
        <RankingCuriositiesSkeleton />
      </div>
    </div>
  </div>
);

export default RankingBandSkeleton;
