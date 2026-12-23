// Componentes
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import CategoryFilter from '../categories/CategoryFilter.jsx';
import DeactivateSoulmatesModal from './DeactivateSoulmatesModal.jsx';
import DismissSoulmateModal from './DismissSoulmateModal.jsx';
import SoulmateCard from './SoulmateCard.jsx';
import SoulmatesEmptyState from './SoulmatesEmptyState.jsx';
import SoulmatesIntro from './SoulmatesIntro.jsx';
// Hooks
import { useSoulmatesPage } from './useSoulmatesPage.js';

const SoulmatesPage = () => {
  const { state, actions, refs } = useSoulmatesPage();

  const renderContent = () => {
    if (state.isError) return <LoadError title="No hemos podido cargar «Almas gemelas»" />;
    if (state.isLoading) return <FeedbackState isLoading description="Cargando..." />;
    if (!state.isEnabled) return <SoulmatesIntro birthdate={state.profile.birthdate} />;
    if (state.people.length === 0) {
      return (
        <SoulmatesEmptyState
          missingVotes={state.meta.missing_votes}
          category={state.categoryFilter.category}
          onClearCategory={state.categoryFilter.clear}
        />
      );
    }

    return (
      <>
        <ol className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {state.people.map((person) => (
            <SoulmateCard
              key={person.id}
              person={person}
              onDismissClick={actions.setPersonToDismiss}
              onRemoved={actions.handleRemoved}
            />
          ))}
        </ol>
        <Pagination meta={state.meta} onPageChange={actions.setPage} />
      </>
    );
  };

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader title="Almas" highlight="gemelas" subtitle="Personas con gustos parecidos a los tuyos.">
        {state.isEnabled && (
          <Button variant="secondary" onClick={() => actions.setIsConfirmingDeactivation(true)}>Desactivar</Button>
        )}
      </PageHeader>

      {state.isEnabled && (
        <CategoryFilter filter={state.categoryFilter} />
      )}

      <div ref={refs.contentRef} tabIndex={-1} className="focus:outline-hidden">
        {renderContent()}
      </div>

      <DismissSoulmateModal
        person={state.personToDismiss}
        onClose={() => actions.setPersonToDismiss(null)}
        onDismissed={actions.handleRemoved}
      />
      <DeactivateSoulmatesModal
        isOpen={state.isConfirmingDeactivation}
        onClose={() => actions.setIsConfirmingDeactivation(false)}
      />
    </div>
  );
};

export default SoulmatesPage;
