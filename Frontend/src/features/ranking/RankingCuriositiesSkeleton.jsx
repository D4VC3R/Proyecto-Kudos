import Skeleton from '../../components/ui/Skeleton.jsx';

// Hueco de unas pocas curiosidades (`Mentions`): no se sabe cuántas vendrán.
const RankingCuriositiesSkeleton = () => (
  <div aria-hidden="true">
    <Skeleton className="mb-5 h-4 w-40" />
    <div className="grid grid-cols-1 gap-x-10 gap-y-7 @3xl:grid-cols-2">
      <Skeleton className="h-36" />
      <div className="grid grid-cols-2 gap-x-6 gap-y-4">
        <Skeleton className="h-36" />
        <Skeleton className="h-36" />
      </div>
    </div>
  </div>
);

export default RankingCuriositiesSkeleton;
