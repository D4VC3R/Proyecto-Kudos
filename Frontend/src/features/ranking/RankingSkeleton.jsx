import Skeleton from "../../components/ui/Skeleton";
import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Copia la estructura del ranking de una categoría (Ranking, PodiumItem y Pagination): filas con el mismo relleno y el
// mismo círculo de puesto, el primero más grande, y la paginación debajo. Así mide lo mismo y el pie no salta al cargar.
// `rows` es el tamaño de página del ranking que sustituye.
const RankingSkeleton = ({ rows }) => (
  <RankingBandSkeleton>
    <ol>
      {Array.from({ length: rows }, (_, i) => (
        <li key={i} className="flex items-center gap-3.5 border-t border-line py-3.5 first:border-t-0">
          <Skeleton className={`shrink-0 rounded-full ${i === 0 ? 'h-16 w-16' : 'h-11 w-11'}`} />
          <Skeleton className={`flex-1 ${i === 0 ? 'h-7' : 'h-5'}`} />
          <Skeleton className="h-6 w-9 shrink-0" />
        </li>
      ))}
    </ol>
  </RankingBandSkeleton>
);
export default RankingSkeleton;
