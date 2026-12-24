import { Link } from 'react-router-dom';
import ItemThumb from '../items/ItemThumb.jsx';
import ScoreStamp from '../items/ScoreStamp.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { formatScore } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';

// Fila del ranking de una categoría a partir del cuarto. Toda la fila es el enlace a la ficha.
const ItemRankingRow = ({ item }) => (
  <li className="border-t border-line first:border-t-0">
    <Link to={buildItemUrl(item)} className={`group flex items-center gap-2.5 rounded-md py-2.5 @md:gap-3.5 ${FOCUS_RING}`}>
      <span aria-hidden="true" className="min-w-6 text-center font-display text-lg font-semibold tabular-nums">{item.rank}</span>
      <ItemThumb item={item} className="h-12 w-8 rounded-sm" />
      <span className="line-clamp-2 min-w-0 flex-1 wrap-anywhere font-display text-small font-semibold leading-tight tracking-tight underline-offset-3 group-hover:underline @md:text-body @md:leading-tight">
        <span className="sr-only">Puesto {item.rank}: </span>
        {item.name}
      </span>
      <ScoreStamp score={formatScore(item.rating_avg)} />
    </Link>
  </li>
);

export default ItemRankingRow;
