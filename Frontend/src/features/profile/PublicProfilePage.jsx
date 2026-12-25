import { Link } from 'react-router-dom';
import { Ban, UserX, UserRound } from 'lucide-react';
// Componentes
import PageSection from '../../components/ui/PageSection.jsx';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import HeaderSkeleton from '../../components/ui/HeaderSkeleton.jsx';
import SliderSkeleton from '../../components/ui/SliderSkeleton.jsx';
import FollowButton from '../follows/FollowButton.jsx';
import FollowersSection from '../follows/FollowersSection.jsx';
import ReportMenu from '../moderation/ReportMenu.jsx';
import BadgeList from '../rewards/BadgeList.jsx';
import ProfileIdentityCard from './ProfileIdentityCard.jsx';
import CulturalDnaCard from './CulturalDnaCard.jsx';
import PublicTopCategoryRow from './PublicTopCategoryRow.jsx';
import PublicListCard from './PublicListCard.jsx';
import PublicReviewCard from './PublicReviewCard.jsx';
// Hooks
import { usePublicProfilePage } from './usePublicProfilePage.js';
import { getProfileTabPath } from './profileTabs.js';
import { formatCount } from '../../lib/formatters.js';

const PublicProfilePage = () => {
  const { state, actions } = usePublicProfilePage();

  if (state.isLoading) {
    return (
      <div className="flex min-h-loading w-full flex-col gap-8">
        <HeaderSkeleton title="Cargando el perfil" />
        <SliderSkeleton />
      </div>
    );
  }

  if (state.blockedUser) {
    return (
      <FeedbackState
        icon={Ban}
        title={`Has bloqueado a ${state.blockedUser.name}`}
        description="Con la sesión iniciada, no ves su perfil, sus comentarios, sus reseñas ni sus listas, y tampoco ve los tuyos."
        customLayoutClass="min-h-loading"
      >
        <div className="flex flex-wrap justify-center gap-3">
          <Button isLoading={state.isUnblocking} onClick={actions.handleUnblock}>Desbloquear</Button>
          <Button as={Link} to="/" variant="secondary">Volver al inicio</Button>
        </div>
      </FeedbackState>
    );
  }

  if (state.isError || !state.profile) {
    return (
      <FeedbackState
        icon={UserX}
        title="No encontramos este perfil"
        description="Puede que sea privado o que no exista."
        customLayoutClass="min-h-loading"
      >
        <Button as={Link} to="/" variant="secondary" isFullWidth>Volver al inicio</Button>
      </FeedbackState>
    );
  }

  const { profile } = state;

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <ProfileIdentityCard
        headingAs="h1"
        username={profile.username}
        avatar={profile.avatar}
        level={profile.level}
        biography={profile.biography}
      >
        <p className="text-small text-ink-muted">
          <span className="font-semibold tabular-nums text-ink">{formatCount(profile.followers_count)}</span>{' '}
          {profile.followers_count === 1 ? 'seguidor' : 'seguidores'}
        </p>
        {state.canToggleFollow && (
          <FollowButton userId={profile.id} name={profile.username} isFollowing={profile.is_following} />
        )}
        {state.canReport && (
          <ReportMenu
            type="user"
            id={profile.id}
            label="del perfil"
            user={{ id: profile.id, name: profile.username }}
            onBlocked={actions.handleBlocked}
          />
        )}
      </ProfileIdentityCard>

      {state.isOwner && (
        <p role="status" className="text-small text-ink-muted">
          {profile.is_public ? (
            'Así ven tu perfil los demás.'
          ) : (
            <>
              Tu perfil es privado: solo lo ves tú. Puedes hacerlo público en{' '}
              <Button as={Link} to={getProfileTabPath('settings')} variant="link">Ajustes</Button>.
            </>
          )}
        </p>
      )}

      {profile.dna && (
        <PageSection id="profile-dna" title="Su ADN cultural">
          <CulturalDnaCard dna={profile.dna} username={profile.username} />
        </PageSection>
      )}

      {state.badges.length > 0 && (
        <PageSection id="profile-badges" title="Insignias">
          <BadgeList badges={state.badges} />
        </PageSection>
      )}

      {state.topByCategory.length > 0 && (
        <PageSection id="profile-favorites" title="Sus favoritos">
          {state.topByCategory.map((group, index) => (
            <PublicTopCategoryRow key={group.category.id} group={group} priority={index === 0} />
          ))}
        </PageSection>
      )}

      {state.lists.length > 0 && (
        <PageSection id="profile-lists" title="Listas">
          <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {state.lists.map((list) => (
              <PublicListCard key={list.id} list={list} />
            ))}
          </ul>
        </PageSection>
      )}

      {state.reviews.length > 0 && (
        <PageSection id="profile-reviews" title="Reseñas recientes">
          <ul className="flex flex-col gap-3">
            {state.reviews.map((review) => (
              <PublicReviewCard key={review.id} review={review} />
            ))}
          </ul>
        </PageSection>
      )}

      {state.isEmpty && (
        <FeedbackState icon={UserRound} titleAs="h2" title="Todavía no hay actividad pública" />
      )}

      {state.isOwner && <FollowersSection />}
    </div>
  );
};

export default PublicProfilePage;
