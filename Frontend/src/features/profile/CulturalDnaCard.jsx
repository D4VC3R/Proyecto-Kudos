import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { formatScore } from '../../lib/formatters.js';
import { formatDecade, getVerdictText } from '../../lib/share/culturalDna.js';
import { formatTitles } from '../../lib/text.js';
import ComparisonItemRow from '../comparison/ComparisonItemRow.jsx';
import ComparisonRating from '../comparison/ComparisonRating.jsx';
import Card from '../../components/ui/Card.jsx';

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

// Las barras son decorativas: el porcentaje y los títulos van en texto.
const CategoryShare = ({ category, titles, percentage }) => {
  const CategoryIcon = resolveCategoryIcon(category);

  return (
    <li className="flex flex-col gap-1">
      <span className="flex flex-wrap items-baseline justify-between gap-x-3">
        <span className="inline-flex items-center gap-2 text-ink">
          <CategoryIcon size={16} aria-hidden="true" />
          {category.name}
        </span>
        <span className="text-small tabular-nums text-ink-muted">{percentage} % · {formatTitles(titles)}</span>
      </span>
      <span aria-hidden="true" className="h-2 overflow-hidden rounded-full bg-line">
        <span className="block h-full bg-accent" style={{ width: `${percentage}%` }} />
      </span>
    </li>
  );
};

/**
 * ADN cultural de una persona. Los apartados sin datos suficientes no se pintan.
 *
 * @param {object} props
 * @param {object} props.dna ADN de la API, con los títulos suficientes (`missing` a 0).
 * @param {string} [props.username] Dueño del ADN, si se lee en su perfil público.
 */
const CulturalDnaCard = ({ dna, username }) => {
  const { categories, genres, decade, community, contrarian } = dna;

  return (
    <Card className="grid gap-8 p-6 md:grid-cols-2">
      <DnaSection title="Reparto por categoría">
        <ul className="grid gap-3">
          {categories.map((entry) => <CategoryShare key={entry.category.id} {...entry} />)}
        </ul>
      </DnaSection>

      {genres.length > 0 && (
        <DnaSection title="Géneros favoritos">
          <ol className="grid gap-2">
            {genres.map(({ name, titles, average }) => (
              <li key={name} className="flex flex-wrap items-baseline justify-between gap-x-3">
                <span className="text-ink">{name}</span>
                <AverageText average={average} titles={titles} />
              </li>
            ))}
          </ol>
        </DnaSection>
      )}

      {decade && (
        <DnaSection title="Década preferida">
          <p className="flex flex-wrap items-baseline gap-x-3">
            <span className="font-display text-h2 text-stamp">{formatDecade(decade.year)}</span>
            <AverageText average={decade.average} titles={decade.titles} />
          </p>
        </DnaSection>
      )}

      {community && (
        <DnaSection title={getVerdictText(community.verdict, !username)}>
          <dl className="flex flex-wrap gap-x-5 gap-y-1 text-small">
            <ComparisonRating label={username ? 'Su media' : 'Tu media'} value={formatScore(community.average)} />
            <ComparisonRating label="Comunidad" value={formatScore(community.community_average)} />
          </dl>
          <p className="text-small text-ink-muted">En {formatTitles(community.titles)} con votos suficientes para comparar.</p>
        </DnaSection>
      )}

      {contrarian && (
        <DnaSection title="La opinión más a contracorriente" className="md:col-span-2">
          <ul>
            <ComparisonItemRow item={contrarian.item} titleAs="h4">
              <dl className="flex shrink-0 flex-wrap gap-x-5 gap-y-1 text-small">
                <ComparisonRating label={username ?? 'Tú'} value={contrarian.rating} />
                <ComparisonRating label="Comunidad" value={formatScore(contrarian.item.rating_avg)} />
              </dl>
            </ComparisonItemRow>
          </ul>
        </DnaSection>
      )}
    </Card>
  );
};

export default CulturalDnaCard;
