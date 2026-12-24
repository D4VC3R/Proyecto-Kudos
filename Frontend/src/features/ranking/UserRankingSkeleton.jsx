import Skeleton from '../../components/ui/Skeleton';
import PodiumSkeleton from './PodiumSkeleton.jsx';
import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Hueco de la primera página del ranking de usuarios: el podio (`Podium`) y las siete filas siguientes
// (`UserRankingRow`), con sus mismos altos para que el pie no salte al cargar.
const UserRankingSkeleton = () => (
  <RankingBandSkeleton headerClassName="max-[22.85rem]:min-h-31 max-[20.7rem]:min-h-38">
    <PodiumSkeleton />
    <ol>
      {Array.from({ length: 7 }, (_, i) => (
        <li key={i} className="flex items-center gap-2.5 border-t border-line py-2.5 first:border-t-0 @md:gap-3.5">
          <Skeleton className="h-5 w-6 shrink-0" />
          <Skeleton className="h-9 w-9 shrink-0 rounded-full" />
          <Skeleton className="h-5 flex-1" />
          <Skeleton className="h-6 w-18 shrink-0 rounded-full" />
        </li>
      ))}
    </ol>
  </RankingBandSkeleton>
);

export default UserRankingSkeleton;
