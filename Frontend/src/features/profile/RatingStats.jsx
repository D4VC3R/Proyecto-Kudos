import { Clapperboard, Tv } from 'lucide-react';
import { formatCount } from '../../lib/formatters.js';
import { formatTitles } from '../../lib/text.js';
import PageSection from '../../components/ui/PageSection.jsx';
import VoteDistribution from '../items/VoteDistribution.jsx';
import MonthlyActivity from './MonthlyActivity.jsx';
import ProfileStatCard from './ProfileStatCard.jsx';
import StatsRecords from './StatsRecords.jsx';
import TopProgress from './TopProgress.jsx';

const formatWithoutData = (count, data) => (count > 0 ? `Sin contar ${formatTitles(count)} sin ${data}.` : null);

/** Lo que sale de los títulos valorados, con al menos uno. Los apartados sin datos no se pintan. */
const RatingStats = ({ stats }) => {
  const { movies, series } = stats.time_spent;
  const topCategories = stats.by_category.filter(({ top_100: { total } }) => total > 0);

  return (
    <>
      <PageSection id="stats-ratings" title="Tus notas">
        <VoteDistribution distribution={stats.ratings.distribution} />
      </PageSection>

      <PageSection id="stats-activity" title="Tu actividad">
        <p className="text-small text-ink-muted">
          Títulos que has valorado en los últimos 12 meses. Si cambias una nota, cuenta en el mes del cambio.
        </p>
        <MonthlyActivity months={stats.monthly_activity} />
      </PageSection>

      {(movies.hours > 0 || series.episodes > 0) && (
        <PageSection id="stats-time" title="Tu tiempo">
          <p className="text-small text-ink-muted">Son cifras aproximadas: cuentan cada título entero y una sola vez.</p>
          <ul className="grid gap-4 md:grid-cols-2">
            {movies.hours > 0 && (
              <ProfileStatCard
                title="Horas de películas"
                value={`Unas ${formatCount(Math.max(1, Math.round(movies.hours)))}`}
                note={formatWithoutData(movies.without_data, 'duración')}
                icon={Clapperboard}
              />
            )}
            {series.episodes > 0 && (
              <ProfileStatCard
                title="Episodios de series"
                value={`Unos ${formatCount(series.episodes)}`}
                note={formatWithoutData(series.without_data, 'número de episodios')}
                icon={Tv}
              />
            )}
          </ul>
        </PageSection>
      )}

      {topCategories.length > 0 && (
        <PageSection id="stats-top" title="Los 100 mejores">
          <p className="text-small text-ink-muted">Cuántos has valorado de los mejor valorados de cada categoría.</p>
          <TopProgress categories={topCategories} />
        </PageSection>
      )}

      {Object.values(stats.records).some(Boolean) && (
        <PageSection id="stats-records" title="Tus récords">
          <StatsRecords records={stats.records} />
        </PageSection>
      )}
    </>
  );
};

export default RatingStats;
