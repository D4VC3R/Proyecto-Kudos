import { MonitorPlay, Save } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import { SourceLink } from '../items/ItemAttribution.jsx';
// Hooks
import { useWatchProviders } from '../items/useItemQueries.js';
import { useProfile } from './useUserQueries.js';
import { useUpdateProfile } from './useUserMutations.js';

// Pestaña «Plataformas» del perfil: las que usa el filtro «En mis plataformas» de Explorar.
const MyPlatformsPage = () => {
  const { data: profile, isError: isProfileError } = useProfile();
  const { data: providers, isError } = useWatchProviders();
  const { mutate: updateProfile, isPending } = useUpdateProfile();

  if (isError || isProfileError) return <LoadError title="No se han podido cargar las plataformas" />;

  if (!profile || !providers) return <FeedbackState isLoading />;

  if (providers.length === 0) {
    return (
      <FeedbackState
        icon={MonitorPlay}
        titleAs="h2"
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
        <div className="flex flex-col gap-2">
          <h2 className="font-display text-h2 text-ink">Mis plataformas</h2>
          <p className="text-small text-ink-muted">
            Marca las que usas y, al explorar películas y series, podrás ver solo lo que está en ellas por suscripción o
            gratis. Solo lo ves tú.
          </p>
        </div>

        <fieldset>
          <legend className="sr-only">Plataformas que usas</legend>
          <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
            {providers.map(({ id, name }) => (
              <Checkbox
                key={id}
                label={name}
                name="platform"
                value={id}
                defaultChecked={profile.watch_provider_ids.includes(id)}
              />
            ))}
          </div>
        </fieldset>

        <div className="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
          <p className="text-small text-ink-muted">
            Datos de <SourceLink href="https://www.justwatch.com/es">JustWatch</SourceLink>
          </p>
          <Button type="submit" isLoading={isPending} icon={Save}>Guardar cambios</Button>
        </div>
      </form>
    </Card>
  );
};

export default MyPlatformsPage;
