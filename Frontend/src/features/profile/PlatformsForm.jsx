import { MonitorPlay, Save } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import JustWatchCredit from '../items/JustWatchCredit.jsx';
import PlatformsFieldset from './PlatformsFieldset.jsx';
// Hooks
import { useWatchProviders } from '../items/useItemQueries.js';
import { useUpdateProfile } from './useUserMutations.js';

// Las plataformas que usa el filtro «En mis plataformas» de Explorar.
const PlatformsForm = ({ profile }) => {
  const { data: providers, isError } = useWatchProviders();
  const { mutate: updateProfile, isPending } = useUpdateProfile();

  if (isError) return <LoadError titleAs="h3" title="No se han podido cargar las plataformas" />;

  if (providers.length === 0) {
    return (
      <FeedbackState
        icon={MonitorPlay}
        titleAs="h3"
        title="Todavía no hay plataformas que elegir"
        description="Aparecerán cuando sepamos dónde ver los títulos del catálogo."
      />
    );
  }

  const handleSubmit = (event) => {
    event.preventDefault();
    updateProfile({ watch_provider_ids: new FormData(event.currentTarget).getAll('platform').map(Number) });
  };

  return (
    <Card className="p-6 md:p-8">
      <form onSubmit={handleSubmit} className="flex flex-col gap-6">
        <PlatformsFieldset providers={providers} selectedIds={profile.watch_provider_ids} />

        <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
          <p className="text-small text-ink-muted">
            <JustWatchCredit />
          </p>
          <Button type="submit" isLoading={isPending} icon={Save}>Guardar cambios</Button>
        </div>
      </form>
    </Card>
  );
};

export default PlatformsForm;
