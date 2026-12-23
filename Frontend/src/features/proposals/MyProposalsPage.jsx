import {FileText, SearchX} from 'lucide-react';
// Componentes
import MyProposalsHeader from './MyProposalsHeader.jsx';
import FeedbackState from "../../components/ui/FeedbackState.jsx";
import MyProposalItemCard from './MyProposalItemCard.jsx';
import MyProposalItemCardSkeleton from './MyProposalItemCardSkeleton.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
// Hooks
import {useMyProposalsPage} from './useMyProposalsPage.js';

const MyProposalsPage = () => {
  const {state, actions} = useMyProposalsPage();

  return (
    <div className="flex w-full flex-col relative">
      <div className="relative flex flex-col gap-6">
        <MyProposalsHeader
          meta={state.meta}
          filters={state.filters}
          updateParams={actions.updateParams}
        />

        {state.showSkeletons ? (
          <div className="grid gap-4">
            {Array.from({length: 4}).map((_, i) => (
              <MyProposalItemCardSkeleton key={i}/>
            ))}
          </div>
        ) : state.proposals.length === 0 ? (
          <FeedbackState
            icon={FileText}
            titleAs="h3"
            title="No tienes propuestas"
            description="Aún no has sugerido ningún ítem. Dirígete a alguna categoría y crea tu primera propuesta para ganar kudos."
            customLayoutClass="rounded-md border border-line bg-surface p-12"
          />
        ) : state.filteredProposals.length === 0 ? (
          <FeedbackState
            icon={SearchX}
            titleAs="h3"
            title="No hay coincidencias"
            description="No encontramos propuestas que coincidan con tu búsqueda actual."
            customLayoutClass="rounded-md border border-dashed border-line p-12"
          />
        ) : (
          <ul className="grid gap-4">
            {state.filteredProposals.map((proposal) => (
              <li key={proposal.id}>
                <MyProposalItemCard
                  proposal={proposal}
                  isDeleting={state.deleteProposal.isPending && state.proposalToDelete?.id === proposal.id}
                  onDeleteClick={actions.setProposalToDelete}
                  onEditClick={actions.handleEditClick}
                />
              </li>
            ))}
          </ul>
        )}
      </div>

      <ConfirmModal
        isOpen={!!state.proposalToDelete}
        onClose={() => actions.setProposalToDelete(null)}
        title="Eliminar propuesta"
        confirmText="Eliminar propuesta"
        isDanger
        mutation={state.deleteProposal}
        variables={state.proposalToDelete?.id}
      >
        ¿Estás seguro de que deseas eliminar la propuesta <strong>{state.proposalToDelete?.name}</strong>?
      </ConfirmModal>
    </div>
  );
};

export default MyProposalsPage;
