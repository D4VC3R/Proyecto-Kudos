import Card from '../../components/ui/Card.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import JustWatchCredit from '../items/JustWatchCredit.jsx';
import PlatformsFieldset from '../profile/PlatformsFieldset.jsx';
import { useWatchProviders } from '../items/useItemQueries.js';
import { useProfile } from '../profile/useUserQueries.js';

// «Mis plataformas» de Ajustes, dentro del formulario de los intereses. Si no se pueden cargar, no sale: es opcional.
const OnboardingPlatforms = () => {
  const { data: profile } = useProfile();
  const { data: providers } = useWatchProviders();

  if (!profile || !providers?.length) return null;

  return (
    <PageSection id="onboarding-platforms" title="Mis plataformas">
      <Card className="flex flex-col gap-6 p-6 md:p-8">
        <PlatformsFieldset providers={providers} selectedIds={profile.watch_provider_ids} />
        <p className="text-small text-ink-muted">
          <JustWatchCredit />
        </p>
      </Card>
    </PageSection>
  );
};

export default OnboardingPlatforms;
