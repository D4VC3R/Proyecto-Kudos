import { formatTitles } from '../../lib/text.js';
import { formatMinutes } from '../items/attributes.js';
import DnaSection, { RatedItem } from './DnaSection.jsx';
import { formatMonth } from './statistics.js';

// Los récords sin datos no se pintan.
const StatsRecords = ({ records: { oldest, longest_movie: longestMovie, contrarian, busiest_month: busiestMonth } }) => (
  <div className="grid gap-6">
    {oldest && (
      <DnaSection title="El título más antiguo">
        <p className="text-small text-ink-muted">Es de {oldest.item.released_at.slice(0, 4)}.</p>
        <RatedItem {...oldest} />
      </DnaSection>
    )}
    {longestMovie && (
      <DnaSection title="La película más larga">
        <p className="text-small text-ink-muted">Dura {formatMinutes(longestMovie.minutes)}.</p>
        <RatedItem item={longestMovie.item} rating={longestMovie.rating} />
      </DnaSection>
    )}
    {contrarian && (
      <DnaSection title="La opinión más a contracorriente">
        <RatedItem {...contrarian} hasCommunity />
      </DnaSection>
    )}
    {busiestMonth && (
      <DnaSection title="El mes con más títulos">
        <p className="flex flex-wrap items-baseline gap-x-3">
          <span className="font-display text-h2 text-stamp">{formatMonth(busiestMonth.month)}</span>
          <span className="text-small text-ink-muted">{formatTitles(busiestMonth.titles)} sin contar lo importado</span>
        </p>
      </DnaSection>
    )}
  </div>
);

export default StatsRecords;
