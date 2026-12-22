import React from 'react';
import SectionHead from '../ui/SectionHead.jsx';
import ComparisonItemRow from './ComparisonItemRow.jsx';

const Rating = ({ label, value }) => (
  <div className="flex items-baseline gap-1.5">
    <dt className="max-w-40 truncate text-ink-muted">{label}</dt>
    <dd className="font-display text-h3 font-semibold tabular-nums text-stamp">
      {value}<span className="sr-only"> de 100</span>
    </dd>
  </div>
);

// Títulos que han valorado los dos, con las dos notas. Sin títulos no se pinta.
const ComparisonRatings = ({ id, title, votes, inviterName }) => votes.length > 0 && (
  <section aria-labelledby={id} className="flex flex-col gap-4">
    <SectionHead id={id} title={title} />
    <ul className="grid gap-3">
      {votes.map(({ item, viewer_rating: viewerRating, inviter_rating: inviterRating }) => (
        <ComparisonItemRow key={item.id} item={item}>
          <dl className="flex shrink-0 flex-wrap gap-x-5 gap-y-1 text-small">
            <Rating label="Tú" value={viewerRating} />
            <Rating label={inviterName} value={inviterRating} />
          </dl>
        </ComparisonItemRow>
      ))}
    </ul>
  </section>
);

export default ComparisonRatings;
