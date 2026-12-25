import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Hueco del ranking de una categoría, con filas como `ItemRankingRow`. `perPage` es el tamaño de página del ranking que
// sustituye.
const RankingSkeleton = ({ perPage }) => (
  <RankingBandSkeleton
    shape="poster"
    rows={perPage - 3}
    thumbClassName="h-12 w-8 rounded-sm"
    figureClassName="w-9"
    descriptionClassName="min-[25.9rem]:h-6"
  />
);

export default RankingSkeleton;
