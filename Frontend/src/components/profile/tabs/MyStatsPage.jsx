import React from 'react';
import {Loader2, AlertCircle, BarChart3, Star, Award, MessageSquare, ThumbsUp, EyeOff, BookmarkPlus, Flame} from 'lucide-react';
// Componentes
import ProfileStatCard from '../../profile/ProfileStatCard.jsx';
import SectionHead from "../../ui/SectionHead.jsx";
// Hooks
import {useProfileStatistics} from '../../../hooks/users/useUserQueries.js';
import FeedbackState from "../../ui/FeedbackState.jsx";
import {formatScore} from '../../../lib/formatters.js';

const MyStatsPage = () => {
  const {data: stats, isLoading, isError} = useProfileStatistics();
  const averageRating = formatScore(stats?.average_rating);

  return (
    <div className="flex w-full flex-col relative">
      <div className="relative flex flex-col gap-6">
        <SectionHead title="Tus estadísticas" />
        <p className="text-small text-ink-muted">Así estás usando Kudos.</p>
        {isLoading ? (
          <FeedbackState icon={Loader2} isLoading/>
        ) : (isError || !stats) ? (
          <FeedbackState
            icon={AlertCircle}
            titleAs="h3"
            title="No hemos podido cargar tus estadísticas"
            description="Hubo un problema al obtener tu información. Inténtalo más tarde."
          />
        ) : (
          <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
            <ProfileStatCard
              title="Kudos globales"
              value={stats.total_kudos}
              icon={Award}
            />
            <ProfileStatCard
              title="Racha actual"
              value={stats.current_login_streak > 1 ? `${stats.current_login_streak} días` : `${stats.current_login_streak} día`}
              icon={Flame}
            />
            <ProfileStatCard
              title="Mayor racha"
              value={stats.max_login_streak > 1 ? `${stats.max_login_streak} días` : `${stats.max_login_streak} día`}
              icon={Flame}
            />
            <ProfileStatCard
              title="Votos totales"
              value={stats.total_votes}
              icon={ThumbsUp}
            />
            <ProfileStatCard
              title="No me interesan"
              value={stats.total_not_interested ?? stats.total_skips}
              icon={EyeOff}
            />
            <ProfileStatCard
              title="En tu wishlist"
              value={stats.total_want ?? 0}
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
              value={stats.favorite_category || '-'}
              icon={Star}
            />
          </ul>
        )}
      </div>
    </div>
  );
};

export default MyStatsPage;
