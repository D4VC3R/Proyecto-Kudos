import { Link } from 'react-router-dom';
import { Bookmark, Dices, Loader2 } from 'lucide-react';
// Componentes
import PageHeader from '../../components/ui/PageHeader.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import Button from '../../components/ui/Button.jsx';
import FadeUp from '../../components/ui/FadeUp.jsx';
import CategoryFilter from '../categories/CategoryFilter.jsx';
import MyVoteItemCardSkeleton from '../votes/MyVoteItemCardSkeleton.jsx';
import WishlistItemCard from './WishlistItemCard.jsx';
import WishlistPickModal from './WishlistPickModal.jsx';
import RateModal from '../votes/RateModal.jsx';
// Hooks
import { useWishlistPage } from './useWishlistPage.js';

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
          <span className="font-semibold tabular-nums text-ink">{state.total}</span> {state.categoryFilter.category ? `en ${state.categoryFilter.category.name}` : 'en tu lista'}
        </p>
      </PageHeader>

      {/* El alto del botón, reservado: aparece cuando la API dice si hay algo que proponer. */}
      <div className="flex min-h-11 items-center gap-3">
        <CategoryFilter filter={state.categoryFilter} />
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
          ) : state.isEmpty && state.categoryFilter.category ? (
            <FeedbackState
              icon={Bookmark}
              title={`No tienes nada de ${state.categoryFilter.category.name} en tu wishlist`}
              titleAs="h2"
              description="Prueba con otra categoría o quita el filtro para verlo todo."
              isBoxed
            >
              <Button variant="secondary" onClick={state.categoryFilter.clear}>Quitar filtro</Button>
            </FeedbackState>
          ) : state.isEmpty ? (
            <FeedbackState
              icon={Bookmark}
              title="Tu wishlist está vacía"
              titleAs="h2"
              description='Cuando descubras algo que no conoces y marques "Me interesa", o pulses "La quiero" en una ficha, aparecerá aquí.'
              isBoxed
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

      <RateModal
        isOpen={!!state.voteToRate}
        onClose={actions.handleCloseRate}
        itemName={state.voteToRate?.item?.name}
        onRate={actions.handleRate}
        isBusy={state.isUpdating}
        error={state.rateError}
      />

      <WishlistPickModal
        title="Elige por mí"
        item={picker.pick?.item}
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
