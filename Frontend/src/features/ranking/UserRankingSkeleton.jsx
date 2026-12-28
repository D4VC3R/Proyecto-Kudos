import RankingBandSkeleton from './RankingBandSkeleton.jsx';

// Hueco del ranking de usuarios, con filas como `UserRankingRow`.
const UserRankingSkeleton = () => (
  <RankingBandSkeleton
    shape="avatar"
    rows={7}
    rowClassName="@md:py-3.5"
    thumbClassName="h-9 w-9 rounded-full @md:h-11 @md:w-11"
    figureClassName="w-18 rounded-full"
  />
);

export default UserRankingSkeleton;
