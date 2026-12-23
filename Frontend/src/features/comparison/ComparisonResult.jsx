import React from 'react';
import { Star } from 'lucide-react';
import { resolveCategoryIcon } from '../../lib/formatters.js';
import { buildComparisonContent } from '../../lib/share/shareImageContent.js';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import ShareImageButtons from '../share/ShareImageButtons.jsx';
import ComparisonItemRow from './ComparisonItemRow.jsx';

const missingText = (missing) => (missing === 1 ? 'Os falta 1 título en común' : `Os faltan ${missing} títulos en común`);

const AffinityByCategory = ({ comparison }) => (
  <>
    <p className="font-display text-display tabular-nums text-stamp">{comparison.percentage} %</p>
    <p className="text-small text-ink-muted">Con {comparison.common} títulos que habéis valorado los dos.</p>
    <ul className="grid gap-3 sm:grid-cols-2">
      {comparison.categories.map(({ category, percentage, missing }) => {
        const CategoryIcon = resolveCategoryIcon(category);
        return (
          <Card as="li" key={category.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span className="inline-flex items-center gap-2 font-semibold text-ink">
              <CategoryIcon size={18} aria-hidden="true" />
              {category.name}
            </span>
            {percentage === null ? (
              <span className="text-small text-ink-muted">{missingText(missing)}</span>
            ) : (
              <span className="font-display text-h3 font-semibold tabular-nums text-stamp">{percentage} %</span>
            )}
          </Card>
        );
      })}
    </ul>
  </>
);

const Suggestions = ({ suggestions, inviterName, onRateClick }) => {
  if (suggestions.length === 0) {
    return (
      <p className="text-ink-muted">
        Ahora mismo no hay más títulos de {inviterName} para valorar. Vuelve más adelante.
      </p>
    );
  }

  return (
    <>
      <p className="text-ink-muted">{inviterName} ha valorado estos títulos. Valora los que conozcas para ver vuestra afinidad.</p>
      <ul className="grid gap-3">
        {suggestions.map((item) => (
          <ComparisonItemRow key={item.id} item={item}>
            <Button
              variant="secondary"
              icon={Star}
              className="shrink-0"
              onClick={() => onRateClick(item)}
              aria-label={`Valorar «${item.name}»`}
            >
              Valorar
            </Button>
          </ComparisonItemRow>
        ))}
      </ul>
    </>
  );
};

/**
 * El porcentaje o, si faltan títulos en común, los que se pueden valorar allí mismo.
 *
 * @param {object} props
 * @param {React.Ref} props.sectionRef Recibe el foco al votar, porque el título valorado desaparece de la lista.
 */
const ComparisonResult = ({ comparison, inviterName, viewerName, onRateClick, sectionRef }) => {
  const isMissing = comparison.percentage === null;

  return (
    <section ref={sectionRef} tabIndex={-1} aria-labelledby="comparison-result" className="flex flex-col gap-4 focus:outline-hidden">
      <SectionHead id="comparison-result" title={isMissing ? missingText(comparison.missing) : 'Vuestra afinidad'} />
      {isMissing ? (
        <Suggestions suggestions={comparison.suggestions} inviterName={inviterName} onRateClick={onRateClick} />
      ) : (
        <>
          <AffinityByCategory comparison={comparison} />
          <ShareImageButtons
            content={buildComparisonContent([viewerName, inviterName], comparison)}
            filename="kudos-afinidad.png"
          />
        </>
      )}
    </section>
  );
};

export default ComparisonResult;
