import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import SharingSwitch from '../profile/SharingSwitch.jsx';
import SoulmatesSetting from '../soulmates/SoulmatesSetting.jsx';
import { SHARING_SETTINGS } from '../profile/sharingSettings.js';
import { useProfile } from '../profile/useUserQueries.js';
import { useUpdateProfile } from '../profile/useUserMutations.js';

const Switches = ({ settings }) => (
  <Card className="divide-y divide-line px-6 py-2 md:px-8">
    {settings.map((setting) => (
      <div key={setting} className="py-4">
        <SharingSwitch setting={setting} />
      </div>
    ))}
  </Card>
);

// Paso de las funciones sociales: qué es cada una, qué verán los demás y su interruptor, los mismos que en Ajustes.
const OnboardingSocialStep = ({ onNext }) => {
  const { data: profile, isLoading } = useProfile();
  const { mutate: updateProfile } = useUpdateProfile({ successMessage: null });
  const hasActive = profile && ['soulmates_enabled', ...Object.keys(SHARING_SETTINGS)].some((setting) => profile[setting]);

  // Dejarlo como está también es decidir. Los interruptores ya lo guardan al tocarlos.
  const keepDisabled = () => {
    if (!profile.social_settings_decided) updateProfile({ social_settings_decided: true });
    onNext();
  };

  return (
    <div className="flex flex-col gap-10">
      {isLoading && <FeedbackState isLoading />}
      {!isLoading && !profile && (
        <LoadError title="No se han podido cargar tus ajustes" description="Puedes seguir y elegirlo después en Ajustes." />
      )}
      {profile && (
        <>
          <PageSection id="onboarding-soulmates" title="Almas gemelas">
            <SoulmatesSetting profile={profile} />
          </PageSection>

          <PageSection id="onboarding-connections" title="Conexiones">
            <p className="max-w-reading text-ink">
              Si pulsas «Conectar» en una de tus almas gemelas o en alguien con quien te compares, y esa persona también lo
              hace, quedáis en contacto: podéis escribiros y buscar qué ver juntos. Hace falta tener activado «Almas gemelas».
            </p>
            <Switches settings={['ratings_visible_to_connections', 'wishlist_matches_enabled']} />
          </PageSection>

          <PageSection id="onboarding-profile" title="Tu perfil y tu ADN">
            <p className="max-w-reading text-ink">
              Tu perfil público es una página que puedes compartir y que otras personas pueden seguir. Tu ADN resume tus
              gustos a partir de tus notas; si no lo muestras, solo lo ves tú.
            </p>
            <Switches settings={['is_public', 'show_dna']} />
          </PageSection>
        </>
      )}

      {hasActive && <Button onClick={onNext} size="lg" isFullWidth>Continuar</Button>}
      {profile && !hasActive && (
        <Button onClick={keepDisabled} variant="ghost" isFullWidth>Dejarlo todo desactivado</Button>
      )}
      {!profile && <Button onClick={onNext} variant="ghost" isFullWidth>Saltar</Button>}
    </div>
  );
};

export default OnboardingSocialStep;
