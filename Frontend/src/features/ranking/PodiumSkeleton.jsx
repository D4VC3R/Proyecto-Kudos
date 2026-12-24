import clsx from 'clsx';
import Skeleton from '../../components/ui/Skeleton';
import { PODIUM_GRID, PODIUM_STEPS } from './podium.js';

// Hueco de un `Podium` completo.
const PodiumSkeleton = ({ shape = 'avatar' }) => (
  <div className={PODIUM_GRID}>
    {[1, 2, 3].map((rank) => (
      <Skeleton key={rank} className={clsx('row-start-1 rounded-b-none', PODIUM_STEPS[shape][rank].place)} />
    ))}
  </div>
);

export default PodiumSkeleton;
