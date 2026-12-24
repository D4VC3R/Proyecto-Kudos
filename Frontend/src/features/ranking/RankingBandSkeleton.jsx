import clsx from 'clsx';
import Skeleton from '../../components/ui/Skeleton';

// Hueco de `RankingBand` con su título y la paginación; la lista la pone cada ranking. La descripción mide dos líneas en
// el móvil: `headerClassName` reserva las que ocupe de más y `descriptionClassName` la acorta donde cabe en una. El filete
// es un `inset-ring` porque un borde le quitaría ancho a la columna y cambiaría de composición antes que el contenido.
const RankingBandSkeleton = ({ headerClassName, descriptionClassName, children }) => (
  <div aria-hidden="true" className="grid grid-cols-1 gap-6 rounded-md inset-ring inset-ring-line px-5 pb-7 pt-8 md:grid-cols-band md:items-start md:gap-10 md:px-10 md:pb-8 md:pt-10">
    <div className={headerClassName}>
      <Skeleton className="h-4 w-24" /><Skeleton className="h-7 w-3/4 md:h-9" /><Skeleton className={clsx('mt-2 h-12 w-full max-w-md md:h-6', descriptionClassName)} />
    </div>
    <div className="@container">
      {children}
      <div className="mt-6 flex flex-col gap-3 border-t border-line pt-4">
        {/* En una columna estrecha, el total y la página van en dos líneas. */}
        <Skeleton className="h-5 w-28 md:@max-[21.5rem]:h-13" />
        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
          {/* Desde `sm` los botones llevan texto y el salto de página ya no cabe a su lado. */}
          <Skeleton className="h-11 w-48 sm:w-full" />
          <Skeleton className="h-11 w-60" />
        </div>
      </div>
    </div>
  </div>
);

export default RankingBandSkeleton;
