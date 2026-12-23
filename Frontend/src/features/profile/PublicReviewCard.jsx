import React from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { Star } from 'lucide-react';
import { formatDate } from '../../lib/formatters';
import { buildItemUrl } from '../../lib/search.js';
import Card from '../../components/ui/Card.jsx';
import Chip from '../../components/ui/Chip.jsx';
import { FOCUS_RING } from '../../components/layout/headerStyles.js';

// Reseña de un usuario en su perfil público o en la actividad de quienes sigues, donde la fecha ya va en la entrada.
const PublicReviewCard = ({ review, as = 'li' }) => {
  const itemUrl = buildItemUrl(review.item);

  return (
    <Card as={as} className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="wrap-break-word font-display text-h3 text-ink">
          {itemUrl ? (
            <Link to={itemUrl} className={clsx('rounded-sm underline-offset-3 hover:underline', FOCUS_RING)}>
              {review.item.name}
            </Link>
          ) : (
            review.item.name
          )}
        </h3>
        <Chip>
          <Star size={12} aria-hidden="true" className="mr-1 text-kudos" />
          <span>Reseña{review.rating != null && <> · {review.rating}<span className="sr-only"> de 100</span></>}</span>
        </Chip>
      </div>
      <p className="whitespace-pre-line text-small text-ink">{review.content}</p>
      {review.created_at && (
        <time dateTime={review.created_at} className="text-caption text-ink-muted">{formatDate(review.created_at)}</time>
      )}
    </Card>
  );
};

export default PublicReviewCard;
