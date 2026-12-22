import React from 'react';
import {Loader2} from 'lucide-react';
// Componentes
import MyVotesHeader from '../../votes/MyVotesHeader.jsx';
import MyVotesEmpty from '../../votes/MyVotesEmpty.jsx';
import MyVoteItemCard from '../../votes/MyVoteItemCard.jsx';
import RateModal from '../../votes/RateModal.jsx';
import MyVoteItemCardSkeleton from '../../ui/skeletons/MyVoteItemCardSkeleton.jsx';
import Modal from '../../ui/Modal.jsx';
import ModalButtons from '../../ui/ModalButtons.jsx';
// Hooks
import {useMyVotesPage} from '../../../hooks/pages/useMyVotesPage.js';

const MyVotesPage = () => {
  const {state, actions, refs} = useMyVotesPage();

  return (
    <div className="flex w-full flex-col relative">
      <div className="relative flex flex-col gap-6">

        <MyVotesHeader
          meta={state.meta}
          currentView={state.currentView}
          currentCategory={state.currentCategory}
          updateParams={actions.updateParams}
        />

        {state.showSkeletons ? (
          <div className="grid gap-4">
            {Array.from({length: 4}).map((_, i) => (
              <MyVoteItemCardSkeleton key={i}/>
            ))}
          </div>
        ) : state.allVotes.length === 0 ? (
          <MyVotesEmpty/>
        ) : (
          <>
            <ul className="grid gap-4">
              {state.allVotes.map((vote) => (
                <li key={vote.id}>
                  <MyVoteItemCard
                    vote={vote}
                    isDeleting={state.isDeleting && state.voteToDelete?.id === vote.id}
                    onDeleteClick={actions.handleOpenDeleteModal}
                    onRateClick={actions.handleOpenRate}
                  />
                </li>
              ))}
            </ul>

            <div ref={refs.lastElementRef} className="flex h-12 w-full items-center justify-center py-4">
              {state.isFetchingNextPage && <Loader2 aria-hidden="true" className="animate-spin text-accent" size={24}/>}
            </div>

            {!state.hasNextPage && state.allVotes.length > 0 && (
              <div className="py-4 text-center text-small text-ink-muted">
                Has llegado al final de tu historial.
              </div>
            )}
          </>
        )}
      </div>

      <Modal
        isOpen={!!state.voteToDelete}
        onClose={actions.handleCloseDeleteModal}
        title="Eliminar voto"
        isBusy={state.isDeleting}
        error={state.deleteError}
        describeContent
        footer={
          <ModalButtons
            onClose={actions.handleCloseDeleteModal}
            onConfirm={actions.handleConfirmDelete}
            isPending={state.isDeleting}
            confirmText="Eliminar voto"
            actionStyle="danger"
          />
        }
      >
        <p className="text-ink">
          ¿Hacer como si nunca hubieras votado <strong>{state.voteToDelete?.item?.name}</strong>?
          No perderás kudos por esta acción, pero volver a votar este elemento tampoco te dará más puntos.
        </p>
      </Modal>

      <RateModal
        isOpen={!!state.voteToRate}
        onClose={actions.handleCloseRate}
        itemName={state.voteToRate?.item?.name}
        savedRating={state.voteToRate?.rating}
        onRate={actions.handleRate}
        isBusy={state.isUpdating}
        error={state.rateError}
      />
    </div>
  );
};

export default MyVotesPage;