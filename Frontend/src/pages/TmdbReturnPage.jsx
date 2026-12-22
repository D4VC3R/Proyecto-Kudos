import React from 'react';
import { Link, Navigate } from 'react-router-dom';
import { Link2Off, Loader2 } from 'lucide-react';
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import { useTmdbReturnPage } from '../hooks/pages/useTmdbReturnPage.js';

// Página a la que TMDB devuelve a la persona después de pedirle permiso.
const TmdbReturnPage = () => {
  const { state, actions } = useTmdbReturnPage();

  if (state.isSuccess) return <Navigate to="/importar" replace />;

  if (!state.errorMessage) {
    return (
      <FeedbackState icon={Loader2} isLoading title="Conectando con TMDB" customLayoutClass="min-h-loading justify-center" />
    );
  }

  return (
    <div role="alert">
      <FeedbackState
        icon={Link2Off}
        title="No hemos podido conectar con TMDB"
        description={state.errorMessage}
        customLayoutClass="min-h-loading justify-center"
      >
        <div className="flex flex-wrap justify-center gap-3">
          {state.canRetry && <Button onClick={actions.retry}>Reintentar</Button>}
          <Button as={Link} to="/importar" variant="secondary">Volver a importar notas</Button>
        </div>
      </FeedbackState>
    </div>
  );
};

export default TmdbReturnPage;
