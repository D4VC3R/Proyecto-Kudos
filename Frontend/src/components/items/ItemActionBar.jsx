import React, { useId } from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { BookmarkCheck, BookmarkPlus, ListPlus, Star, Trash2 } from 'lucide-react';
import Button from '../ui/Button.jsx';
import KudosBadge from '../ui/KudosBadge.jsx';
import Modal from '../ui/Modal.jsx';
import AddToListButton from '../lists/AddToListButton.jsx';
import VoteScoreLevels from '../votes/VoteScoreLevels.jsx';
import { ITEM_ACTION, ITEM_ACTION_MAIN, ITEM_ACTIONS_ROW } from './itemActionStyles.js';
import { useItemVote } from '../../hooks/votes/useItemVote.js';
import { VOTE_TYPE_BADGES } from '../../lib/constants.js';

// Icono y texto de «La quiero». Los dos estados ocupan la misma celda, para que el botón mida siempre lo que el más largo:
// si cambiara de ancho al marcarlo, movería al de al lado. El que no toca lleva `invisible`, que también lo quita del
// nombre accesible. Marcado, dice el estado y no la acción («Quitar»), que contradiría a `aria-pressed`.
const WantContent = ({ isWanted = false }) => (
  <span className="grid justify-items-center">
    {[
      { label: 'La quiero', icon: BookmarkPlus, isCurrent: !isWanted },
      { label: VOTE_TYPE_BADGES.want.label, icon: BookmarkCheck, isCurrent: isWanted },
    ].map(({ label, icon: Icon, isCurrent }) => (
      <span key={label} className={clsx('col-start-1 row-start-1 inline-flex items-center gap-2', !isCurrent && 'invisible')}>
        <Icon size={18} className="shrink-0" />
        {label}
      </span>
    ))}
  </span>
);

// Las tres acciones tal como se ven sin votar: con ellas se pintan los enlaces al login y la barra desactivada.
const ACTIONS = [
  { id: 'rate', content: 'Valorar', icon: Star, variant: 'primary', className: ITEM_ACTION_MAIN },
  { id: 'want', content: <WantContent />, variant: 'secondary', className: ITEM_ACTION },
  { id: 'list', content: 'Añadir a lista', icon: ListPlus, variant: 'secondary', className: ITEM_ACTION },
];

// Barra de acciones de la ficha: valorar, wishlist y añadir a una lista. «No me interesa» solo se marca en la cola de
// «Descubrir»; aquí, si ya lo está, se dice y se puede deshacer. Los botones no se desactivan mientras se envía el voto
// (perderían el foco del teclado): es `useItemVote` quien ignora los clics repetidos.
const ItemActionBar = ({ item, className }) => {
  const { state, actions, refs } = useItemVote(item);
  const hintId = useId();
  const dismissedId = useId();
  const isRated = state.score !== null;
  const isWanted = state.voteType === 'want';

  if (!state.isAuthenticated || !state.isVerified) {
    return (
      <div className={className}>
        <div role="group" aria-label="Acciones" aria-describedby={state.isAuthenticated ? hintId : undefined} className={ITEM_ACTIONS_ROW}>
          {ACTIONS.map(({ id, content, ...buttonProps }) => (
            state.isAuthenticated ? (
              <Button key={id} disabled {...buttonProps}>{content}</Button>
            ) : (
              <Button key={id} as={Link} to="/login" state={state.loginLinkState} {...buttonProps}>{content}</Button>
            )
          ))}
        </div>
        {state.isAuthenticated && (
          <p id={hintId} className="mt-2 text-small text-ink-muted">Verifica tu correo para votar y añadir a tus listas.</p>
        )}
      </div>
    );
  }

  return (
    <div className={className}>
      <div
        ref={refs.barRef}
        role="group"
        aria-label="Acciones"
        aria-describedby={isRated ? hintId : undefined}
        tabIndex={-1}
        className={clsx(ITEM_ACTIONS_ROW, 'outline-hidden')}
      >
        <Button
          onClick={actions.handleOpenRate}
          aria-haspopup="dialog"
          variant={isRated ? 'secondary' : 'primary'}
          icon={Star}
          className={ITEM_ACTION_MAIN}
        >
          {isRated ? (
            <span><span>Tu nota: {state.score}</span><span className="sr-only">. Cambiar o quitar</span></span>
          ) : (
            'Valorar'
          )}
        </Button>
        {/* La API no convierte una nota en «La quiero»: primero hay que quitarla. */}
        <Button
          onClick={actions.handleToggleWant}
          aria-pressed={isWanted}
          disabled={isRated}
          variant="secondary"
          className={ITEM_ACTION}
        >
          <WantContent isWanted={isWanted} />
        </Button>
        <AddToListButton item={item} variant="detail" className={ITEM_ACTION} />
      </div>

      {state.voteType === 'not_interested' && (
        <p className="mt-2 flex flex-wrap items-center gap-x-2 text-small text-ink-muted">
          <span id={dismissedId}>Lo marcaste como «No me interesa».</span>
          <Button ref={refs.undoRef} onClick={actions.handleRemove} variant="link" aria-describedby={dismissedId} className="min-h-8">
            Deshacer
          </Button>
        </p>
      )}
      {isRated && (
        <p id={hintId} className="mt-2 text-small text-ink-muted">
          Para usar «La quiero», quita antes tu nota.
        </p>
      )}
      <p role="status" className="text-small text-ink-muted">
        {state.kudosAwarded > 0 && (
          <span className="mt-2 inline-block">
            Tu voto suma <KudosBadge value={state.kudosAwarded}>+{state.kudosAwarded}</KudosBadge>
          </span>
        )}
      </p>

      <Modal
        isOpen={state.isRating}
        onClose={actions.handleCloseRate}
        title={item.name}
        isBusy={state.isBusy}
        error={state.rateError}
        footer={isRated && (
          <Button onClick={actions.handleRemove} disabled={state.isBusy} variant="ghost" icon={Trash2} className="text-danger">
            Quitar nota
          </Button>
        )}
      >
        <VoteScoreLevels
          onRate={actions.handleRate}
          isPending={state.isBusy}
          currentScore={state.score}
          showKeys={false}
          stacked
        />
      </Modal>
    </div>
  );
};

export default ItemActionBar;
