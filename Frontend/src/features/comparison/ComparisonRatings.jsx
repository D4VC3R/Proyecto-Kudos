import PageSection from '../../components/ui/PageSection.jsx';
import ComparisonItemRow from './ComparisonItemRow.jsx';
import ComparisonRating from './ComparisonRating.jsx';

// Títulos que han valorado los dos, con las dos notas. Sin títulos no se pinta.
const ComparisonRatings = ({ id, title, votes, inviterName }) => votes.length > 0 && (
  <PageSection id={id} title={title}>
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
  </PageSection>
);

export default ComparisonRatings;
