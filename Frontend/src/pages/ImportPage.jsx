import React from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, Loader2 } from 'lucide-react';
// Componentes
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import Modal from '../components/ui/Modal.jsx';
import ModalButtons from '../components/ui/ModalButtons.jsx';
import PageHeader from '../components/ui/PageHeader.jsx';
import ImportColumnsForm from '../components/imports/ImportColumnsForm.jsx';
import ImportDoubtfulList from '../components/imports/ImportDoubtfulList.jsx';
import ImportProgress from '../components/imports/ImportProgress.jsx';
import ImportResult from '../components/imports/ImportResult.jsx';
import ImportStart from '../components/imports/ImportStart.jsx';
import ImportSummary from '../components/imports/ImportSummary.jsx';
// Hooks
import { useImportPage } from '../hooks/pages/useImportPage.js';
import { ONBOARDING_PATH } from '../lib/onboarding.js';

// Lo que se anuncia al terminar una espera, esté donde esté el foco.
const ANNOUNCEMENTS = {
  ready: 'Búsqueda terminada',
  result: 'Importación terminada',
};

const ImportPage = () => {
  const { state, actions, refs } = useImportPage();
  const { phase, latest } = state;
  const { headingRef } = refs;

  const renderPhase = () => {
    if (phase === 'loading') return <FeedbackState icon={Loader2} isLoading description="Cargando..." />;
    if (state.isError && !latest) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No hemos podido cargar tus importaciones"
          titleAs="h2"
          description="Inténtalo más tarde."
        />
      );
    }
    if (phase === 'columns') {
      return (
        <ImportColumnsForm
          headingRef={headingRef}
          {...state.unrecognized}
          onSubmit={actions.submitColumns}
          onDiscard={actions.discardFile}
          isUploading={state.isUploading}
          error={state.uploadError}
        />
      );
    }
    if (phase === 'matching' || phase === 'importing') {
      return <ImportProgress headingRef={headingRef} voteImport={latest} onCancel={actions.openCancel} />;
    }
    if (phase === 'ready') {
      return (
        <>
          <ImportSummary
            headingRef={headingRef}
            voteImport={latest}
            onChangeScale={actions.changeScale}
            onConfirm={actions.confirm}
            isConfirming={state.isConfirming}
            onCancel={actions.openCancel}
          />
          {(latest.counts.doubtful > 0 || state.doubtfulRows.length > 0) && (
            <ImportDoubtfulList
              rows={state.doubtfulRows}
              scale={latest.scale}
              onChoose={actions.chooseCandidate}
              isLoading={state.isLoadingDoubtful}
              isError={state.isDoubtfulError}
              hasMore={state.hasMoreDoubtful}
              onLoadMore={actions.loadMoreDoubtful}
              isFetchingMore={state.isFetchingMoreDoubtful}
            />
          )}
        </>
      );
    }
    if (phase === 'result') {
      return (
        <ImportResult
          headingRef={headingRef}
          voteImport={latest}
          onStartAgain={actions.startAgain}
          isOnboarding={state.isOnboarding}
          onboardingLinkState={state.onboardingLinkState}
        />
      );
    }
    return (
      <ImportStart
        headingRef={headingRef}
        lastFinished={state.lastFinished}
        serviceId={state.serviceId}
        onSelectService={actions.selectService}
        onSelectFile={actions.uploadFile}
        isUploading={state.isUploading}
        onConnect={actions.connectTmdb}
        isConnecting={state.isConnecting}
        error={state.uploadError}
      />
    );
  };

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader title="Importa" highlight="tus notas" subtitle="Tráete lo que ya has valorado en otro sitio.">
        {state.isOnboarding && phase !== 'result' && (
          <Button as={Link} to={ONBOARDING_PATH} state={state.onboardingLinkState} variant="link">Volver a mis intereses</Button>
        )}
      </PageHeader>
      <p role="status" className="sr-only">{ANNOUNCEMENTS[phase]}</p>

      <div className="flex w-full max-w-3xl flex-col gap-10">{renderPhase()}</div>

      <Modal
        isOpen={state.isCancelOpen}
        onClose={actions.closeCancel}
        title="Cancelar la importación"
        isBusy={state.isCancelling}
        describeContent
        footer={(
          <ModalButtons
            onClose={actions.closeCancel}
            onConfirm={actions.cancel}
            isPending={state.isCancelling}
            confirmText="Cancelar la importación"
            cancelText="Volver"
            actionStyle="danger"
          />
        )}
      >
        <p>No se importará nada y tendrás que volver a empezar.</p>
      </Modal>
    </div>
  );
};

export default ImportPage;
