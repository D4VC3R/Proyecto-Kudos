import { formatCount } from '../../lib/formatters.js';
import { formatTitles } from '../../lib/text.js';
import { getActivityBars } from './statistics.js';

// Títulos valorados en cada uno de los últimos 12 meses. Las barras son decorativas: las cifras van en texto. Lo importado
// se distingue por la barra hueca y por su línea de texto, no por el color.
const MonthlyActivity = ({ months }) => (
  <ul aria-label="Títulos valorados cada mes" className="grid gap-1 text-caption">
    {getActivityBars(months).map(({ month, name, shortName, rated, imported, ratedWidth, importedWidth }) => (
      <li key={month} className="grid grid-cols-dist items-center gap-x-2">
        <span className="text-ink">
          <span aria-hidden="true">{shortName}</span>
          <span className="sr-only">{name}: </span>
        </span>
        <span aria-hidden="true" className="flex h-3 overflow-hidden rounded-full bg-line">
          <span className="bg-accent" style={{ width: `${ratedWidth}%` }} />
          {imported > 0 && <span className="border-2 border-accent bg-surface" style={{ width: `${importedWidth}%` }} />}
        </span>
        <span className="text-right tabular-nums text-ink-muted">
          <span aria-hidden="true">{formatCount(rated)}</span>
          <span className="sr-only">{formatTitles(rated)} a mano</span>
        </span>
        {imported > 0 && (
          <span className="col-start-2 text-ink-muted">y {formatCount(imported)} {imported === 1 ? 'importado' : 'importados'}</span>
        )}
      </li>
    ))}
  </ul>
);

export default MonthlyActivity;
