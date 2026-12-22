import React from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, Link2Off } from 'lucide-react';
// Componentes
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import HeaderSkeleton from '../components/ui/skeletons/HeaderSkeleton.jsx';
import SliderSkeleton from '../components/ui/skeletons/SliderSkeleton.jsx';
import ProfileIdentityCard from '../components/profile/ProfileIdentityCard.jsx';
import ComparisonConnection from '../components/comparison/ComparisonConnection.jsx';
import ComparisonRatings from '../components/comparison/ComparisonRatings.jsx';
import ComparisonResult from '../components/comparison/ComparisonResult.jsx';
import RateModal from '../components/votes/RateModal.jsx';
// Hooks
import { useComparisonPage } from '../hooks/pages/useComparisonPage.js';
import { formatCount } from '../lib/formatters.js';
import { getProfileTabPath } from '../lib/profileTabs.js';

const ComparisonPage = () => {
  const { state, actions, refs } = useComparisonPage();

  if (state.isLoading) {
    return (
      <div className="flex min-h-loading w-full flex-col gap-8">
        <HeaderSkeleton title="Cargando la comparación" />
        <SliderSkeleton />
      </div>
    );
  }

  if (state.isError) {
    return (
      <FeedbackState
        icon={state.isNotFound ? Link2Off : AlertTriangle}
        title={state.isNotFound ? 'Este enlace no es válido' : 'No hemos podido cargar la comparación'}
        description={state.isNotFound
          ? 'Puede que lo hayan anulado o que esté incompleto. Pide a quien te lo envió que te pase otro.'
          : 'Inténtalo más tarde.'}
        actionText="Volver al inicio"
        onAction={actions.handleGoHome}
        customLayoutClass="min-h-loading"
      />
    );
  }

  const { inviter, comparison, isOwner } = state;

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <ProfileIdentityCard headingAs="h1" username={inviter.name} avatar={inviter.avatar}>
        <p className="w-full text-ink">
          Ha valorado {inviter.rated_count === 1 ? '1 título' : `${formatCount(inviter.rated_count)} títulos`}.
          {!isOwner && ' Te invita a comparar vuestros gustos.'}
        </p>
        {!isOwner && !comparison && (
          <>
            <p className="w-full text-small text-ink-muted">Para ver cuánto coincidís, entra con tu cuenta.</p>
            <Button as={Link} to="/register" state={state.authLinkState}>Crear cuenta</Button>
            <Button as={Link} to="/login" state={state.authLinkState} variant="secondary">Iniciar sesión</Button>
          </>
        )}
      </ProfileIdentityCard>

      {isOwner && (
        <p role="status" className="text-small text-ink-muted">
          Este es tu enlace: así lo ve quien aún no ha entrado con su cuenta. Compártelo o anúlalo en{' '}
          <Button as={Link} to={getProfileTabPath('compare')} variant="link">Compara tus gustos</Button>.
        </p>
      )}

      {comparison && (
        <>
          <ComparisonConnection code={state.code} inviterName={inviter.name} status={comparison.connection_status} />
          <ComparisonResult
            comparison={comparison}
            inviterName={inviter.name}
            viewerName={state.viewerName}
            onRateClick={actions.handleOpenRate}
            sectionRef={refs.resultRef}
          />
          <ComparisonRatings id="comparison-matches" title="En qué coincidís" votes={comparison.matches} inviterName={inviter.name} />
          <ComparisonRatings
            id="comparison-disagreements"
            title="En qué discrepáis"
            votes={comparison.disagreements}
            inviterName={inviter.name}
          />
        </>
      )}

      <RateModal
        isOpen={Boolean(state.itemToRate)}
        onClose={actions.handleCloseRate}
        itemName={state.itemToRate?.name}
        onRate={actions.handleRate}
        isBusy={state.isVoting}
        error={state.rateError}
      />
    </div>
  );
};

export default ComparisonPage;
