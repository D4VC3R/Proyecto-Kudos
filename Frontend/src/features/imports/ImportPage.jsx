import { Link } from 'react-router-dom';
// Componentes
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import ImportColumnsForm from './ImportColumnsForm.jsx';
import ImportConfirmBar from './ImportConfirmBar.jsx';
import ImportDoubtfulList from './ImportDoubtfulList.jsx';
import ImportList from './ImportList.jsx';
import ImportProgress from './ImportProgress.jsx';
import ImportResult from './ImportResult.jsx';
import ImportStart from './ImportStart.jsx';
import ImportSummary from './ImportSummary.jsx';
// Hooks
import { getImportGroups } from './imports.js';
import { useImportPage } from './useImportPage.js';
import { ONBOARDING_PATH } from '../onboarding/onboarding.js';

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
    if (phase === 'loading') return <FeedbackState isLoading description="Cargando..." />;
    if (state.isError && !latest) return <LoadError title="No se han podido cargar tus importaciones" />;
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
          <ImportSummary headingRef={headingRef} voteImport={latest} onChangeScale={actions.changeScale} />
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
          {getImportGroups(latest.counts).length > 0 && <ImportList voteImport={latest} />}
          <ImportConfirmBar
            counts={latest.counts}
            onConfirm={actions.confirm}
            isConfirming={state.isConfirming}
            onCancel={actions.openCancel}
          />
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
          <Button as={Link} to={ONBOARDING_PATH} variant="link">Volver a los primeros pasos</Button>
        )}
      </PageHeader>
      <p role="status" className="sr-only">{ANNOUNCEMENTS[phase]}</p>

      <div className="flex w-full max-w-3xl flex-col gap-10">{renderPhase()}</div>

      <ConfirmModal
        isOpen={state.isCancelOpen}
        onClose={actions.closeCancel}
        title="Cancelar la importación"
        confirmText="Cancelar la importación"
        cancelText="Volver"
        isDanger
        mutation={state.cancelImport}
        variables={latest?.id}
      >
        <p>No se importará nada y tendrás que volver a empezar.</p>
      </ConfirmModal>
    </div>
  );
};

export default ImportPage;
