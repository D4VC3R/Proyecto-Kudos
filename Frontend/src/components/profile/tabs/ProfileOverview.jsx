import React from 'react';
import {Link} from 'react-router-dom';
import {useSessionStore} from '../../../store/useSessionStore.js';
import {getProfileTabPath} from '../../../lib/profileTabs.js';
import Button from '../../ui/Button.jsx';
import Card from '../../ui/Card.jsx';
import ProfileIdentityCard from '../../profile/ProfileIdentityCard.jsx';
import ProfileEditForm from '../../profile/ProfileEditForm.jsx';

const ProfileOverview = ({profile}) => {
  const user = useSessionStore((state) => state.user);

  return (
    <div className="flex w-full flex-col gap-6">
      {/* Solo con `false`: una sesión guardada antes de existir el campo no sabe si lo tiene hasta que se actualiza. */}
      {user?.has_recovery_code === false && (
        <Card className="flex flex-col gap-3 border-warning/60 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-small text-ink">
            No tienes código de recuperación. Sin él, si olvidas la contraseña no podrás recuperar tu cuenta.
          </p>
          <Button as={Link} to={getProfileTabPath('privacy')} variant="secondary" className="shrink-0">
            Generar código
          </Button>
        </Card>
      )}

      <div className="flex w-full flex-col gap-6 lg:flex-row lg:items-start">
        <ProfileIdentityCard
          className="lg:w-96 lg:shrink-0"
          username={profile?.username}
          avatar={profile?.avatar}
          email={profile?.email}
          kudos={profile?.total_kudos ?? user?.total_kudos ?? 0}
          isAdmin={user?.role === 'admin'}
        >
          {profile?.username && (
            <Button as={Link} to={`/u/${profile.username}`} variant="link">
              Ver mi perfil público
            </Button>
          )}
        </ProfileIdentityCard>

        <ProfileEditForm profile={profile}/>
      </div>
    </div>
  );
};

export default ProfileOverview;
