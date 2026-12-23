import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { Star, Trash2 } from 'lucide-react';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { formatDate } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';
import Button from '../../components/ui/Button.jsx';
import Chip from '../../components/ui/Chip.jsx';
import ItemThumb from '../items/ItemThumb.jsx';
import { FOCUS_RING } from '../../components/layout/headerStyles.js';
import { getVoteType } from './votes.js';

const VOTE_TYPE_LABELS = {
  vote: 'Votado',
  want: 'En tu wishlist',
  not_interested: 'No te interesa',
};

// Tarjeta de un voto del historial: solo pinta; cambiar la nota y borrar llegan por props.
const MyVoteItemCard = ({ vote, isDeleting, onDeleteClick, onRateClick }) => {
  const isRated = vote.type === 'vote';
  const item = vote.item;
  const name = item?.name || 'Ítem desconocido';
  const itemUrl = item ? buildItemUrl(item) : null;
  const CategoryIcon = resolveCategoryIcon(item?.category);

  return (
    <article data-my-vote-card className="flex flex-col gap-4 rounded-md border border-line bg-surface p-4 sm:flex-row sm:items-center">
      <div className="flex min-w-0 flex-1 items-start gap-4">
        <ItemThumb item={item} />

        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="font-display text-h3 text-ink line-clamp-2">
              {itemUrl ? (
                <Link to={itemUrl} className={clsx('rounded-sm underline-offset-3 hover:underline', FOCUS_RING)}>{name}</Link>
              ) : (
                name
              )}
            </h3>
            <Chip>{VOTE_TYPE_LABELS[getVoteType(vote)]}</Chip>
          </div>

          <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-small text-ink-muted">
            {item?.category?.name && (
              <span className="inline-flex items-center gap-1 text-ink">
                <CategoryIcon size={14} aria-hidden="true" />
                {item.category.name}
              </span>
            )}
            <time dateTime={vote.voted_at}>{formatDate(vote.voted_at)}</time>
          </p>

          {isRated && (
            <p className="mt-2 text-small text-ink">
              Tu nota: <span className="font-display font-semibold tabular-nums text-stamp">{vote.rating}</span> de 100
            </p>
          )}
        </div>
      </div>

      <div className="flex flex-wrap gap-2 sm:shrink-0">
        {isRated && (
          <Button
            variant="ghost"
            icon={Star}
            onClick={() => onRateClick(vote)}
            aria-haspopup="dialog"
            aria-label={`Cambiar la nota de «${name}»`}
          >
            Cambiar nota
          </Button>
        )}
        <Button
          variant="ghost"
          icon={Trash2}
          className="text-danger"
          onClick={() => onDeleteClick(vote)}
          isLoading={isDeleting}
          aria-label={`Eliminar el voto de «${name}»`}
        >
          Eliminar
        </Button>
      </div>
    </article>
  );
};

export default MyVoteItemCard;
