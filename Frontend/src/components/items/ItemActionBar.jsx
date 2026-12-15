import React, { useId } from 'react';
import { Link } from 'react-router-dom';
import { BookmarkCheck, BookmarkPlus, EyeOff, ListPlus, Star, Trash2 } from 'lucide-react';
import Button from '../ui/Button.jsx';
import KudosBadge from '../ui/KudosBadge.jsx';
import Modal from '../ui/Modal.jsx';
import AddToListButton from '../lists/AddToListButton.jsx';
import VoteScoreLevels from '../votes/VoteScoreLevels.jsx';
import { ITEM_ACTIONS_ROW } from './itemActionStyles.js';
import { useItemVote } from '../../hooks/votes/useItemVote.js';

// Las cuatro acciones tal como se ven sin votar: con ellas se pintan los enlaces al login y la barra desactivada.
const ACTIONS = [
  { label: 'Valorar', icon: Star, variant: 'primary' },
  { label: 'La quiero', icon: BookmarkPlus, variant: 'secondary' },
  { label: 'No me interesa', icon: EyeOff, variant: 'secondary' },
  { label: 'Añadir a lista', icon: ListPlus, variant: 'secondary' },
];

// En la rejilla de móvil, «No me interesa» no cabe en una línea con el relleno normal.
const ACTION = 'px-2 sm:px-4';

// Barra de acciones de la ficha: valorar, wishlist, «No me interesa» y añadir a una lista. Los botones no se desactivan
// mientras se envía el voto (perderían el foco del teclado): es `useItemVote` quien ignora los clics repetidos.
const ItemActionBar = ({ item, className }) => {
  const { state, actions } = useItemVote(item);
  const hintId = useId();
  const isRated = state.score !== null;

  if (!state.isAuthenticated || !state.isVerified) {
    return (
      <div className={className}>
        <div role="group" aria-label="Acciones" aria-describedby={state.isAuthenticated ? hintId : undefined} className={ITEM_ACTIONS_ROW}>
          {ACTIONS.map(({ label, icon, variant }) => (
            state.isAuthenticated ? (
              <Button key={label} disabled variant={variant} icon={icon} className={ACTION}>{label}</Button>
            ) : (
              <Button key={label} as={Link} to="/login" state={state.loginLinkState} variant={variant} icon={icon} className={ACTION}>
                {label}
              </Button>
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
      <div role="group" aria-label="Acciones" aria-describedby={isRated ? hintId : undefined} className={ITEM_ACTIONS_ROW}>
        <Button
          onClick={actions.handleOpenRate}
          aria-haspopup="dialog"
          variant={isRated ? 'secondary' : 'primary'}
          icon={Star}
          className={ACTION}
        >
          {isRated ? (
            <span><span>Tu nota: {state.score}</span><span className="sr-only">. Cambiar o quitar</span></span>
          ) : (
            'Valorar'
          )}
        </Button>
        {/* La API no convierte una nota en «La quiero» ni en «No me interesa»: primero hay que quitarla. */}
        <Button
          onClick={actions.handleToggleWant}
          aria-pressed={state.voteType === 'want'}
          disabled={isRated}
          variant="secondary"
          icon={state.voteType === 'want' ? BookmarkCheck : BookmarkPlus}
          className={ACTION}
        >
          La quiero
        </Button>
        <Button
          onClick={actions.handleToggleNotInterested}
          aria-pressed={state.voteType === 'not_interested'}
          disabled={isRated}
          variant="secondary"
          icon={EyeOff}
          className={ACTION}
        >
          No me interesa
        </Button>
        <AddToListButton item={item} variant="detail" />
      </div>

      {isRated && (
        <p id={hintId} className="mt-2 text-small text-ink-muted">
          Para usar «La quiero» o «No me interesa», quita antes tu nota.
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
