import { Link, Navigate } from 'react-router-dom';
import { Link2Off } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import { useTmdbReturnPage } from './useTmdbReturnPage.js';
import { ONBOARDING_PATH } from '../onboarding/onboarding.js';

// Página a la que TMDB devuelve a la persona después de pedirle permiso.
const TmdbReturnPage = () => {
  const { state, actions } = useTmdbReturnPage();

  if (state.isSuccess) return <Navigate to="/importar" replace />;

  if (!state.errorMessage) {
    return (
      <FeedbackState isLoading title="Conectando con TMDB" customLayoutClass="min-h-loading justify-center" />
    );
  }

  return (
    <div role="alert">
      <FeedbackState
        icon={Link2Off}
        title="No se ha podido conectar con TMDB"
        description={state.errorMessage}
        customLayoutClass="min-h-loading justify-center"
      >
        <div className="flex flex-wrap justify-center gap-3">
          {state.canRetry && <Button onClick={actions.retry}>Reintentar</Button>}
          <Button as={Link} to={state.isOnboarding ? ONBOARDING_PATH : '/importar'} variant="secondary">
            {state.isOnboarding ? 'Volver a los primeros pasos' : 'Volver a importar notas'}
          </Button>
        </div>
      </FeedbackState>
    </div>
  );
};

export default TmdbReturnPage;
