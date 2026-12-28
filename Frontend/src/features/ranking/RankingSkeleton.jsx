import Skeleton from '../../components/ui/Skeleton';
import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Hueco del ranking de una categoría, con filas como `ItemRankingRow`. `perPage` es el tamaño de página del ranking que
// sustituye.
const RankingSkeleton = ({ perPage }) => (
  <RankingBandSkeleton shape="poster" rows={perPage - 3} thumbClassName="h-12 w-8 rounded-sm" figureClassName="w-9">
    <Skeleton className="mb-5 h-7 w-40 md:h-9 lg:-mb-9" />
  </RankingBandSkeleton>
);

export default RankingSkeleton;
