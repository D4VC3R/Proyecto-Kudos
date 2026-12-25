import {Link} from 'react-router-dom';
import {BarChart3, Star, Award, Compass, MessageSquare, ThumbsUp, EyeOff, BookmarkPlus, Flame} from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import OwnerOnlyNote from './OwnerOnlyNote.jsx';
import ProfileStatCard from './ProfileStatCard.jsx';
import RatingStats from './RatingStats.jsx';
import SectionHead from "../../components/ui/SectionHead.jsx";
// Hooks
import {useProfileStatistics} from './useUserQueries.js';
import FeedbackState from "../../components/ui/FeedbackState.jsx";
import LoadError from '../../components/ui/LoadError.jsx';
import {formatCount, formatScore} from '../../lib/formatters.js';
import {formatDays} from '../../lib/text.js';
import {getFavoriteCategory} from './statistics.js';

// Los títulos valorados, la media y la categoría favorita salen de `ratings` y `by_category`, como el resto de la página:
// `total_votes`, `average_rating` y `favorite_category` cuentan también los títulos retirados y no cuadrarían.
const MyStatsPage = () => {
  const {data: stats, isLoading, isError} = useProfileStatistics();
  const averageRating = formatScore(stats?.ratings.average);

  return (
    <div className="flex w-full flex-col relative">
      <div className="relative flex flex-col gap-6">
        <SectionHead title="Tus estadísticas" />
        <p className="text-small text-ink-muted">Así estás usando Kudos.</p>
        <OwnerOnlyNote>Esta página solo la ves tú.</OwnerOnlyNote>
        {isLoading ? (
          <FeedbackState isLoading/>
        ) : (isError || !stats) ? (
          <LoadError titleAs="h3" title="No se han podido cargar tus estadísticas" />
        ) : (
          <>
            <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
              <ProfileStatCard
                title="Kudos globales"
                value={stats.total_kudos}
                icon={Award}
              />
              <ProfileStatCard
                title="Racha actual"
                value={formatDays(stats.current_login_streak)}
                icon={Flame}
              />
              <ProfileStatCard
                title="Mayor racha"
                value={formatDays(stats.max_login_streak)}
                icon={Flame}
              />
              <ProfileStatCard
                title="Títulos valorados"
                value={formatCount(stats.ratings.titles)}
                icon={ThumbsUp}
              />
              <ProfileStatCard
                title="No me interesan"
                value={stats.total_not_interested}
                icon={EyeOff}
              />
              <ProfileStatCard
                title="En tu wishlist"
                value={stats.total_want}
                icon={BookmarkPlus}
              />
              <ProfileStatCard
                title="Puntuación media"
                value={averageRating === null ? '-' : <>{averageRating}<span className="sr-only"> de 100</span></>}
                icon={Star}
              />
              <ProfileStatCard
                title="Propuestas aceptadas"
                value={stats.accepted_proposals}
                icon={BarChart3}
              />
              <ProfileStatCard
                title="Comentarios"
                value={stats.total_comments}
                icon={MessageSquare}
              />
              <ProfileStatCard
                title="Categoría favorita"
                value={getFavoriteCategory(stats.by_category) ?? '-'}
                icon={Star}
              />
            </ul>
            {stats.ratings.titles > 0 ? <RatingStats stats={stats}/> : (
              <FeedbackState
                icon={Star}
                titleAs="h3"
                title="Aún no has valorado nada"
                description="Valora lo que ya conoces y verás aquí tus notas, tu actividad y tus récords."
              >
                <Button as={Link} to="/descubrir" icon={Compass}>Descubrir títulos</Button>
              </FeedbackState>
            )}
          </>
        )}
      </div>
    </div>
  );
};

export default MyStatsPage;
