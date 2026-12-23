import { formatDate } from '../../lib/formatters.js';
import { formatTitles } from '../../lib/text.js';
import RatedItemsRow from '../items/RatedItemsRow.jsx';
import PublicListCard from '../profile/PublicListCard.jsx';
import PublicReviewCard from '../profile/PublicReviewCard.jsx';
import Avatar from '../../components/ui/Avatar.jsx';
import UserLink from '../../components/ui/UserLink.jsx';

const ACTIONS = {
  rating: ({ ratings }) => `ha valorado ${formatTitles(ratings.length)}`,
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
        <Avatar src={user.avatar} className="h-10 w-10 bg-line" />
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
