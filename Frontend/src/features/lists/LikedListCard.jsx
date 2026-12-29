import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { Heart } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import ListCollage from './ListCollage.jsx';
import { ListByline } from './ListMeta.jsx';
import { useUnlikeList } from './useListMutations.js';
import { hasText } from '../../lib/text.js';
import { FOCUS_RING } from '../../components/ui/styles.js';

// Tarjeta de una lista en «Me gustan». El enlace del título ocupa toda la tarjeta; el del autor y el botón van por
// encima (`relative`).
const LikedListCard = ({ list, onUnliked }) => {
  const unlikeList = useUnlikeList();

  return (
    <Card className="relative flex h-full flex-col gap-3 transition-colors hover:border-ink">
      <ListCollage entries={list.items} />
      <h2 className="font-display text-xl font-semibold leading-tight tracking-tight text-ink">
        <Link
          to={`/listas/${list.slug}`}
          className={clsx('line-clamp-2 rounded-sm wrap-anywhere after:absolute after:inset-0', FOCUS_RING)}
        >
          {list.title}
        </Link>
      </h2>

      <p className="flex flex-wrap items-center gap-2 text-small text-ink-muted">
        <span>
          <ListByline list={list} count={list.items_count} />
        </span>
        <span className="inline-flex items-center gap-1">
          <Heart size={14} className="shrink-0" aria-hidden="true" />
          <span className="tabular-nums">{list.likes_count}</span> me gusta
        </span>
      </p>

      {hasText(list.description) && <p className="line-clamp-2 text-small text-ink-muted">{list.description}</p>}

      <div className="mt-auto border-t border-line pt-3">
        <Button
          onClick={() => unlikeList.mutate(list.id, { onSuccess: () => onUnliked(list) })}
          variant="ghost"
          isLoading={unlikeList.isPending}
          aria-label={`Quitar me gusta de «${list.title}»`}
          className="relative w-full"
        >
          <Heart size={16} className="shrink-0 fill-current text-danger" aria-hidden="true" />
          Quitar me gusta
        </Button>
      </div>
    </Card>
  );
};

export default LikedListCard;
