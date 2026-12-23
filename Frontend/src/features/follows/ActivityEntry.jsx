import React from 'react';
import { UserCircle } from 'lucide-react';
import { formatDate } from '../../lib/formatters.js';
import RatedItemsRow from '../items/RatedItemsRow.jsx';
import PublicListCard from '../profile/PublicListCard.jsx';
import PublicReviewCard from '../profile/PublicReviewCard.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import UserLink from '../../components/ui/UserLink.jsx';

const ACTIONS = {
  rating: ({ ratings }) => `ha valorado ${ratings.length === 1 ? '1 título' : `${ratings.length} títulos`}`,
  review: () => 'ha escrito una reseña',
  list: () => 'ha publicado una lista',
};

/**
 * Lo que ha hecho una persona a la que sigues.
 *
 * @param {object} props
 * @param {object} props.entry Entrada de `groupActivity`.
 * @param {boolean} props.isFirst La primera de la página: sus imágenes no esperan.
 */
const ActivityEntry = ({ entry, isFirst }) => {
  const { id, type, user, happened_at: happenedAt } = entry;
  const headingId = `activity-${id}`;

  return (
    <li className="flex flex-col gap-4 border-t border-rule pt-4">
      <div className="flex items-center gap-3">
        <div className="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-line text-ink-muted">
          <StorageImage src={user.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
        </div>
        <div className="min-w-0">
          <h2 id={headingId} className="wrap-break-word text-ink">
            <UserLink username={user.username} className="font-semibold">{user.name}</UserLink> {ACTIONS[type](entry)}
          </h2>
          <time dateTime={happenedAt} className="text-caption text-ink-muted">{formatDate(happenedAt)}</time>
        </div>
      </div>

      {type === 'rating' && <RatedItemsRow entries={entry.ratings} labelledBy={headingId} priority={isFirst} />}
      {type === 'review' && <PublicReviewCard as="div" review={entry} />}
      {type === 'list' && <div className="sm:max-w-sm"><PublicListCard as="div" list={entry.list} /></div>}
    </li>
  );
};

export default ActivityEntry;
