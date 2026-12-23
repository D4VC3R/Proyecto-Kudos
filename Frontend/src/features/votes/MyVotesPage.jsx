import {Link} from 'react-router-dom';
import {Loader2, ThumbsUp} from 'lucide-react';
// Componentes
import MyVotesHeader from './MyVotesHeader.jsx';
import MyVoteItemCard from './MyVoteItemCard.jsx';
import RateModal from './RateModal.jsx';
import MyVoteItemCardSkeleton from './MyVoteItemCardSkeleton.jsx';
import Button from '../../components/ui/Button.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
// Hooks
import {useMyVotesPage} from './useMyVotesPage.js';

const MyVotesPage = () => {
  const {state, actions, refs} = useMyVotesPage();

  return (
    <div className="flex w-full flex-col relative">
      <div className="relative flex flex-col gap-6">

        <MyVotesHeader total={state.total} filters={state.filters} onFilterChange={actions.changeFilter}/>

        {state.isLoading ? (
          <div className="grid gap-4">
            {Array.from({length: 4}).map((_, i) => (
              <MyVoteItemCardSkeleton key={i}/>
            ))}
          </div>
        ) : state.votes.length === 0 ? (
          <FeedbackState
            icon={ThumbsUp}
            titleAs="h3"
            title="No tienes votos registrados"
            description="Aún no has valorado ningún ítem."
            customLayoutClass="rounded-md border border-line bg-surface p-12"
          >
            <Button as={Link} to="/descubrir" variant="primary" size="lg">
              Comenzar a votar
            </Button>
          </FeedbackState>
        ) : (
          <>
            <ul className="grid gap-4">
              {state.votes.map((vote) => (
                <li key={vote.id}>
                  <MyVoteItemCard
                    vote={vote}
                    isDeleting={state.deleteVote.isPending && state.voteToDelete?.id === vote.id}
                    onDeleteClick={actions.setVoteToDelete}
                    onRateClick={actions.openRate}
                  />
                </li>
              ))}
            </ul>

            <div ref={refs.lastElementRef} className="flex h-12 w-full items-center justify-center py-4">
              {state.isFetchingNextPage && <Loader2 aria-hidden="true" className="animate-spin text-accent" size={24}/>}
            </div>

            {!state.hasNextPage && (
              <div className="py-4 text-center text-small text-ink-muted">
                Has llegado al final de tu historial.
              </div>
            )}
          </>
        )}
      </div>

      <ConfirmModal
        isOpen={!!state.voteToDelete}
        onClose={() => actions.setVoteToDelete(null)}
        title="Eliminar voto"
        confirmText="Eliminar voto"
        isDanger
        mutation={state.deleteVote}
        variables={state.voteToDelete?.id}
      >
        ¿Hacer como si nunca hubieras votado <strong>{state.voteToDelete?.item?.name}</strong>?
        No perderás kudos por esta acción, pero volver a votar este elemento tampoco te dará más puntos.
      </ConfirmModal>

      <RateModal {...state.rateModal}/>
    </div>
  );
};

export default MyVotesPage;
