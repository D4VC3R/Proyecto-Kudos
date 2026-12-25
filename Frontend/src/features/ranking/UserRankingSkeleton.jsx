import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Hueco del ranking de usuarios, con filas como `UserRankingRow`.
const UserRankingSkeleton = () => (
  <RankingBandSkeleton
    shape="avatar"
    rows={7}
    thumbClassName="h-9 w-9 rounded-full"
    figureClassName="w-18 rounded-full"
    headerClassName="max-[22.85rem]:min-h-31 max-[20.7rem]:min-h-38"
  />
);

export default UserRankingSkeleton;
