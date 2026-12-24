import Skeleton from "../../components/ui/Skeleton";

// Copia la estructura del ranking real (Ranking, PodiumItem y Pagination): filas con el mismo relleno y el mismo
// círculo de puesto, el primero más grande, y la paginación debajo. Así mide lo mismo y el pie no salta al cargar.
// `rows` es el tamaño de página del ranking que sustituye y `withAvatar`, el hueco de la foto en el de usuarios.
const RankingSkeleton = ({ rows: rowCount = 10, withAvatar = false }) => {
  const rows = Array.from({ length: rowCount });

  return (
    <div aria-hidden="true" className="grid grid-cols-1 gap-6 rounded-md border border-line px-5 pb-7 pt-8 md:grid-cols-band md:items-start md:gap-10 md:px-10 md:pb-8 md:pt-10">
      <div>
        <Skeleton className="h-4 w-24" /><Skeleton className="h-7 w-3/4 md:h-9" /><Skeleton className="mt-2 h-12 w-full max-w-md md:h-6" />
      </div>
      <div>
        <ol>
          {rows.map((_, i) => (
            <li key={i} className="flex items-center gap-3.5 border-t border-line py-3.5 first:border-t-0">
              <Skeleton className={`shrink-0 rounded-full ${i === 0 ? 'h-16 w-16' : 'h-11 w-11'}`} />
              {withAvatar && <Skeleton className="h-10 w-10 shrink-0 rounded-full" />}
              <Skeleton className={`flex-1 ${i === 0 ? 'h-7' : 'h-5'}`} />
              <Skeleton className="h-6 w-9 shrink-0" />
            </li>
          ))}
        </ol>
        <div className="mt-6 flex flex-col gap-3 border-t border-line pt-4">
          <Skeleton className="h-5 w-28" />
          <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
            <Skeleton className="h-11 w-48 sm:w-96" />
            <Skeleton className="h-11 w-60" />
          </div>
        </div>
      </div>
    </div>
  );
};
export default RankingSkeleton;
