import { formatScore } from '../../lib/formatters.js';
import { formatDecade } from '../../lib/share/culturalDna.js';
import { formatTitles } from '../../lib/text.js';
import ComparisonItemRow from '../comparison/ComparisonItemRow.jsx';
import ComparisonRating from '../comparison/ComparisonRating.jsx';

/** Un apartado del ADN o de los récords. */
const DnaSection = ({ title, className = '', children }) => (
  <section className={`flex min-w-0 flex-col gap-3 ${className}`}>
    <h3 className="font-display text-h3 text-ink">{title}</h3>
    {children}
  </section>
);

const AverageText = ({ average, titles }) => (
  <span className="text-small tabular-nums text-ink-muted">
    Media {formatScore(average)}<span className="sr-only"> de 100</span> · {formatTitles(titles)}
  </span>
);

/** Géneros, personas, países… con la nota media de sus títulos. */
export const RatedGroups = ({ groups }) => (
  <ol className="grid gap-2">
    {groups.map(({ name, titles, average }) => (
      <li key={name} className="flex flex-wrap items-baseline justify-between gap-x-3">
        <span className="text-ink">{name}</span>
        <AverageText average={average} titles={titles} />
      </li>
    ))}
  </ol>
);

export const FavoriteDecade = ({ year, average, titles }) => (
  <DnaSection title="Década preferida">
    <p className="flex flex-wrap items-baseline gap-x-3">
      <span className="font-display text-h2 text-stamp">{formatDecade(year)}</span>
      <AverageText average={average} titles={titles} />
    </p>
  </DnaSection>
);

/** Un título con la nota de su dueño y, con `hasCommunity`, la de la comunidad. */
export const RatedItem = ({ item, rating, label = 'Tú', hasCommunity = false }) => (
  <ul>
    <ComparisonItemRow item={item} titleAs="h4">
      <dl className="flex shrink-0 flex-wrap gap-x-5 gap-y-1 text-small">
        <ComparisonRating label={label} value={rating} />
        {hasCommunity && <ComparisonRating label="Comunidad" value={formatScore(item.rating_avg)} />}
      </dl>
    </ComparisonItemRow>
  </ul>
);

export default DnaSection;
