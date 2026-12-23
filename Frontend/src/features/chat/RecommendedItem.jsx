import React, { useId } from 'react';
import { Link } from 'react-router-dom';
import { Star } from 'lucide-react';
import { useItemVote } from '../votes/useItemVote.js';
import { buildItemUrl } from '../../lib/search.js';
import ItemThumb from '../items/ItemThumb.jsx';
import WantContent from '../votes/WantContent.jsx';
import { FOCUS_RING } from '../../components/layout/headerStyles.js';
import Button from '../../components/ui/Button.jsx';
import RateModal from '../votes/RateModal.jsx';

const VoteActions = ({ item }) => {
  const { state, actions } = useItemVote(item);
  const isRated = state.rating !== null;

  return (
    <div className="flex flex-wrap gap-2">
      <Button onClick={actions.handleOpenRate} aria-haspopup="dialog" variant="secondary" icon={Star}>
        {isRated ? `Tu nota: ${state.rating}` : 'Valorar'}
      </Button>
      {/* La API no convierte una nota en «La quiero». */}
      {!isRated && (
        <Button onClick={actions.handleToggleWant} aria-pressed={state.voteType === 'want'} variant="secondary">
          <WantContent isWanted={state.voteType === 'want'} />
        </Button>
      )}
      <RateModal
        isOpen={state.isRating}
        onClose={actions.handleCloseRate}
        itemName={item.name}
        savedRating={state.rating}
        onRate={actions.handleRate}
        onRemove={isRated ? actions.handleRemove : undefined}
        isBusy={state.isBusy}
        error={state.rateError}
      />
    </div>
  );
};

/**
 * El título que recomienda un mensaje, con enlace a su ficha.
 *
 * @param {object} props
 * @param {object | null} props.item `null` si su ficha ya no está visible.
 * @param {boolean} props.canVote Quien lo recibe puede valorarlo o guardarlo sin salir de la conversación.
 */
const RecommendedItem = ({ item, canVote }) => {
  const titleId = useId();

  if (!item) return <p className="text-ink-muted">El título recomendado ya no está disponible.</p>;

  return (
    <div role="group" aria-labelledby={titleId} className="flex flex-col gap-3">
      <div className="flex items-start gap-3">
        <ItemThumb item={item} />
        <div className="min-w-0">
          <p className="text-caption text-ink-muted">Te recomiendo</p>
          <Link id={titleId} to={buildItemUrl(item)} className={`rounded-sm font-semibold underline underline-offset-3 ${FOCUS_RING}`}>
            {item.name}
          </Link>
          <p className="text-caption text-ink-muted">{item.category.name}</p>
        </div>
      </div>
      {canVote && <VoteActions item={item} />}
    </div>
  );
};

export default RecommendedItem;
