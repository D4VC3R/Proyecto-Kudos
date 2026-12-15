import React from 'react';
import { Link } from 'react-router-dom';
import { Bookmark, Dices, Filter, Loader2 } from 'lucide-react';
// Componentes
import PageHeader from '../components/ui/PageHeader.jsx';
import SectionHead from '../components/ui/SectionHead.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import Button from '../components/ui/Button.jsx';
import FadeUp from '../components/animations/FadeUp.jsx';
import Modal from '../components/ui/Modal.jsx';
import SelectFilter from '../components/ui/SelectFilter.jsx';
import MyVoteItemCardSkeleton from '../components/ui/skeletons/MyVoteItemCardSkeleton.jsx';
import WishlistItemCard from '../components/votes/WishlistItemCard.jsx';
import WishlistPickModal from '../components/votes/WishlistPickModal.jsx';
import VoteScoreLevels from '../components/votes/VoteScoreLevels.jsx';
// Hooks
import { useWishlistPage } from '../hooks/pages/useWishlistPage.js';

const WishlistPage = () => {
  const { state, actions, refs } = useWishlistPage();
  const { picker } = state;

  const renderSection = (id, title, votes) => votes.length > 0 && (
    <section aria-labelledby={id} className="flex flex-col gap-4">
      <SectionHead id={id} title={title}>
        <span className="text-small tabular-nums text-ink-muted">{votes.length}</span>
      </SectionHead>
      <ul className="grid gap-3">
        {votes.map((vote) => (
          <li key={vote.id}>
            <WishlistItemCard
              vote={vote}
              onRateClick={actions.handleOpenRate}
              onRemoveClick={actions.handleRemove}
              isRemoving={state.removingId === vote.id}
              isBusy={state.isBusy}
            />
          </li>
        ))}
      </ul>
    </section>
  );

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader
        title="Tu"
        highlight="Wishlist"
        subtitle="Lo que te interesa y aún no has visto o jugado."
      >
        <p className="text-small text-ink-muted">
          <span className="font-semibold tabular-nums text-ink">{state.total}</span> {state.category ? `en ${state.category.name}` : 'en tu lista'}
        </p>
      </PageHeader>

      {/* El alto del botón, reservado: aparece cuando la API dice si hay algo que proponer. */}
      <div className="flex min-h-11 items-center gap-3">
        <div ref={refs.filterRef} className="min-w-0">
          <SelectFilter
            label="Categoría"
            icon={Filter}
            value={state.category?.slug ?? ''}
            onChange={(event) => actions.handleCategoryChange(event.target.value)}
            options={state.categoryOptions}
            defaultOption="Todas las categorías"
          />
        </div>
        {picker.canPick && (
          <Button
            variant="secondary"
            icon={Dices}
            className="shrink-0"
            onClick={picker.handlePick}
            aria-disabled={picker.isPicking}
          >
            Elige por mí
          </Button>
        )}
      </div>

      <FadeUp className="w-full max-w-4xl">
        <div ref={refs.listRef} tabIndex={-1} className="flex flex-col gap-8 outline-hidden">
          {state.showSkeletons ? (
            <div className="grid gap-4">
              {Array.from({ length: 4 }).map((_, i) => (
                <MyVoteItemCardSkeleton key={i}/>
              ))}
            </div>
          ) : state.isEmpty && state.category ? (
            <FeedbackState
              icon={Bookmark}
              title={`No tienes nada de ${state.category.name} en tu wishlist`}
              titleAs="h2"
              description="Prueba con otra categoría o quita el filtro para verlo todo."
              customLayoutClass="rounded-md border border-line bg-surface p-8 sm:p-12"
            >
              <Button variant="secondary" onClick={actions.handleClearCategory}>Quitar filtro</Button>
            </FeedbackState>
          ) : state.isEmpty ? (
            <FeedbackState
              icon={Bookmark}
              title="Tu wishlist está vacía"
              titleAs="h2"
              description='Cuando descubras algo que no conoces y marques "Me interesa", o pulses "La quiero" en una ficha, aparecerá aquí.'
              customLayoutClass="rounded-md border border-line bg-surface p-8 sm:p-12"
            >
              <Button as={Link} to="/descubrir" variant="primary" size="lg">
                Descubrir
              </Button>
            </FeedbackState>
          ) : (
            <>
              {renderSection('wishlist-available', 'Ya disponible', state.available)}
              {renderSection('wishlist-upcoming', 'Próximamente', state.upcoming)}

              <div ref={refs.lastElementRef} className="flex h-12 w-full items-center justify-center py-4">
                {state.isFetchingNextPage && <Loader2 aria-hidden="true" className="animate-spin text-accent" size={24}/>}
              </div>
            </>
          )}
        </div>
      </FadeUp>

      <Modal
        isOpen={!!state.voteToRate}
        onClose={actions.handleCloseRate}
        title={state.voteToRate?.item?.name}
        isBusy={state.isUpdating}
        error={state.rateError}
      >
        <VoteScoreLevels
          onRate={actions.handleRate}
          isPending={state.isUpdating}
          showKeys={false}
          stacked
        />
      </Modal>

      <WishlistPickModal
        vote={picker.pick}
        hasAnother={picker.hasAnother}
        isPicking={picker.isPicking}
        error={picker.error}
        onAnother={picker.handlePickAnother}
        onClose={picker.handleClosePick}
      />
    </div>
  );
};

export default WishlistPage;
