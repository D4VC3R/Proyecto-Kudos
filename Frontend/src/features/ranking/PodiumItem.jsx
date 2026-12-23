import clsx from 'clsx';
import { Link } from 'react-router-dom';
import RankCircle from './RankCircle.jsx';
import ScoreStamp from '../items/ScoreStamp.jsx';
import { formatScore } from '../../lib/formatters.js';
import { FOCUS_RING } from '../../components/ui/styles.js';

// Fila del ranking de una categoría: el primero, en dorado y más grande. Toda la fila es el enlace a la ficha.
const PodiumItem = ({ item, rank, to }) => {
  const first = rank === 1;

  return (
    <li className="border-t border-line first:border-t-0">
      <Link
        to={to}
        className={`group flex items-center gap-3.5 rounded-md py-3.5 ${FOCUS_RING}`}
      >
        <RankCircle rank={rank} />
        <span
          className={clsx(
            'min-w-0 flex-1 line-clamp-2 font-display font-semibold leading-tight underline-offset-3 group-hover:underline',
            first ? 'text-2xl' : 'text-lg',
          )}
        >
          <span className="sr-only">Puesto {rank}: </span>
          {item.name}
        </span>
        <ScoreStamp score={formatScore(item.rating_avg)} />
      </Link>
    </li>
  );
};

export default PodiumItem;
