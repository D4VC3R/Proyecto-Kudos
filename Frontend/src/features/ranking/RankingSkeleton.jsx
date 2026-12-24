import Skeleton from "../../components/ui/Skeleton";
import PodiumSkeleton from './PodiumSkeleton.jsx';
import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Hueco de la primera página del ranking de una categoría: el podio y las filas siguientes (`ItemRankingRow`), con sus
// mismos altos para que el pie no salte al cargar. `perPage` es el tamaño de página del ranking que sustituye.
const RankingSkeleton = ({ perPage }) => (
  <RankingBandSkeleton descriptionClassName="min-[25.9rem]:h-6">
    <PodiumSkeleton shape="poster" />
    <ol>
      {Array.from({ length: perPage - 3 }, (_, i) => (
        <li key={i} className="flex items-center gap-2.5 border-t border-line py-2.5 first:border-t-0 @md:gap-3.5">
          <Skeleton className="h-5 w-6 shrink-0" />
          <Skeleton className="h-12 w-8 shrink-0 rounded-sm" />
          <Skeleton className="h-5 flex-1" />
          <Skeleton className="h-6 w-9 shrink-0" />
        </li>
      ))}
    </ol>
  </RankingBandSkeleton>
);
export default RankingSkeleton;
