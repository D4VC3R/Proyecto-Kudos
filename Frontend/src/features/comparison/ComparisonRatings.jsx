import React from 'react';
import SectionHead from '../../components/ui/SectionHead.jsx';
import ComparisonItemRow from './ComparisonItemRow.jsx';
import ComparisonRating from './ComparisonRating.jsx';

// Títulos que han valorado los dos, con las dos notas. Sin títulos no se pinta.
const ComparisonRatings = ({ id, title, votes, inviterName }) => votes.length > 0 && (
  <section aria-labelledby={id} className="flex flex-col gap-4">
    <SectionHead id={id} title={title} />
    <ul className="grid gap-3">
      {votes.map(({ item, viewer_rating: viewerRating, inviter_rating: inviterRating }) => (
        <ComparisonItemRow key={item.id} item={item}>
          <dl className="flex shrink-0 flex-wrap gap-x-5 gap-y-1 text-small">
            <ComparisonRating label="Tú" value={viewerRating} />
            <ComparisonRating label={inviterName} value={inviterRating} />
          </dl>
        </ComparisonItemRow>
      ))}
    </ul>
  </section>
);

export default ComparisonRatings;
