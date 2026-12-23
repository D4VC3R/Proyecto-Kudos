import React from 'react';
import { Link } from 'react-router-dom';
import { Ban, UserX, UserRound } from 'lucide-react';
// Componentes
import SectionHead from '../components/ui/SectionHead.jsx';
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import HeaderSkeleton from '../components/ui/skeletons/HeaderSkeleton.jsx';
import SliderSkeleton from '../components/ui/skeletons/SliderSkeleton.jsx';
import FollowButton from '../components/follows/FollowButton.jsx';
import FollowersSection from '../components/follows/FollowersSection.jsx';
import ReportMenu from '../components/reports/ReportMenu.jsx';
import ProfileIdentityCard from '../components/profile/ProfileIdentityCard.jsx';
import CulturalDnaCard from '../components/profile/CulturalDnaCard.jsx';
import PublicTopCategoryRow from '../components/profile/PublicTopCategoryRow.jsx';
import PublicListCard from '../components/profile/PublicListCard.jsx';
import PublicReviewCard from '../components/profile/PublicReviewCard.jsx';
// Hooks
import { usePublicProfilePage } from '../hooks/pages/usePublicProfilePage.js';
import { formatCount } from '../lib/formatters.js';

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
          <Button variant="secondary" onClick={actions.handleGoHome}>Volver al inicio</Button>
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
        actionText="Volver al inicio"
        onAction={actions.handleGoHome}
        customLayoutClass="min-h-loading"
      />
    );
  }

  const { profile } = state;

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <ProfileIdentityCard
        headingAs="h1"
        username={profile.username}
        avatar={profile.avatar}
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
            label="perfil"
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
              <Button as={Link} to="/profile" variant="link">Mi perfil</Button>.
            </>
          )}
        </p>
      )}

      {profile.dna && (
        <section aria-labelledby="profile-dna" className="flex flex-col gap-4">
          <SectionHead id="profile-dna" title="Su ADN cultural" />
          <CulturalDnaCard dna={profile.dna} username={profile.username} />
        </section>
      )}

      {state.topByCategory.length > 0 && (
        <section aria-labelledby="profile-favorites" className="flex flex-col gap-4">
          <SectionHead id="profile-favorites" title="Sus favoritos" />
          {state.topByCategory.map((group, index) => (
            <PublicTopCategoryRow key={group.category.id} group={group} priority={index === 0} />
          ))}
        </section>
      )}

      {state.lists.length > 0 && (
        <section aria-labelledby="profile-lists" className="flex flex-col gap-4">
          <SectionHead id="profile-lists" title="Listas" />
          <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {state.lists.map((list) => (
              <PublicListCard key={list.id} list={list} />
            ))}
          </ul>
        </section>
      )}

      {state.reviews.length > 0 && (
        <section aria-labelledby="profile-reviews" className="flex flex-col gap-4">
          <SectionHead id="profile-reviews" title="Reseñas recientes" />
          <ul className="flex flex-col gap-3">
            {state.reviews.map((review) => (
              <PublicReviewCard key={review.id} review={review} />
            ))}
          </ul>
        </section>
      )}

      {state.isEmpty && (
        <FeedbackState icon={UserRound} titleAs="h2" title="Todavía no hay actividad pública" />
      )}

      {state.isOwner && <FollowersSection />}
    </div>
  );
};

export default PublicProfilePage;
