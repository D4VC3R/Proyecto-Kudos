import React from 'react';
import { AlertTriangle, Filter, Loader2 } from 'lucide-react';
// Componentes
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import PageHeader from '../components/ui/PageHeader.jsx';
import Pagination from '../components/ui/Pagination.jsx';
import SelectFilter from '../components/ui/SelectFilter.jsx';
import DeactivateSoulmatesModal from '../components/soulmates/DeactivateSoulmatesModal.jsx';
import DismissSoulmateModal from '../components/soulmates/DismissSoulmateModal.jsx';
import SoulmateCard from '../components/soulmates/SoulmateCard.jsx';
import SoulmatesEmptyState from '../components/soulmates/SoulmatesEmptyState.jsx';
import SoulmatesIntro from '../components/soulmates/SoulmatesIntro.jsx';
// Hooks
import { useSoulmatesPage } from '../hooks/pages/useSoulmatesPage.js';

const SoulmatesPage = () => {
  const { state, actions, refs } = useSoulmatesPage();

  const renderContent = () => {
    if (state.isError) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No hemos podido cargar «Almas gemelas»"
          titleAs="h2"
          description="Inténtalo más tarde."
        />
      );
    }
    if (state.isLoading) return <FeedbackState icon={Loader2} isLoading description="Cargando..." />;
    if (!state.isEnabled) return <SoulmatesIntro birthdate={state.profile.birthdate} />;
    if (state.people.length === 0) {
      return (
        <SoulmatesEmptyState
          missingVotes={state.meta.missing_votes}
          category={state.category}
          onClearCategory={actions.handleClearCategory}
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
        <div ref={refs.filterRef}>
          <SelectFilter
            label="Categoría"
            icon={Filter}
            value={state.category?.slug ?? ''}
            onChange={(event) => actions.handleCategoryChange(event.target.value)}
            options={state.categoryOptions}
            defaultOption="Todas las categorías"
          />
        </div>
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
