import React, { useId } from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { BookmarkCheck, BookmarkPlus, CircleCheck, EyeOff, ListPlus, Star, Trash2 } from 'lucide-react';
import Button from '../ui/Button.jsx';
import KudosBadge from '../ui/KudosBadge.jsx';
import Modal from '../ui/Modal.jsx';
import AddToListButton from '../lists/AddToListButton.jsx';
import VoteScoreLevels from '../votes/VoteScoreLevels.jsx';
import { ITEM_ACTIONS_ROW } from './itemActionStyles.js';
import { useItemVote } from '../../hooks/votes/useItemVote.js';
import { VOTE_TYPE_BADGES } from '../../lib/constants.js';

// Las cuatro acciones tal como se ven sin votar: con ellas se pintan los enlaces al login y la barra desactivada.
const ACTIONS = [
  { label: 'Valorar', icon: Star, variant: 'primary' },
  { label: 'La quiero', icon: BookmarkPlus, variant: 'secondary' },
  { label: 'No me interesa', icon: EyeOff, variant: 'secondary' },
  { label: 'Añadir a lista', icon: ListPlus, variant: 'secondary' },
];

// En la rejilla de móvil, «No me interesa» no cabe en una línea con el relleno normal.
const ACTION = 'px-2 sm:px-4';

// Icono y texto de un botón que se marca y se desmarca. Los dos estados ocupan la misma celda, para que el botón mida
// siempre lo que el más largo: si cambiara de ancho, en algunos anchos la fila se partiría en dos y la página saltaría.
// El estado que no toca lleva `invisible`, que también lo quita del nombre accesible.
const ToggleContent = ({ isPressed, off, on }) => (
  <span className="grid justify-items-center">
    {[off, on].map(({ label, icon: Icon }, index) => (
      <span
        key={label}
        className={clsx('col-start-1 row-start-1 inline-flex items-center gap-2', isPressed !== (index === 1) && 'invisible')}
      >
        <Icon size={18} className="shrink-0" />
        {label}
      </span>
    ))}
  </span>
);

// Barra de acciones de la ficha: valorar, wishlist, «No me interesa» y añadir a una lista. Los botones no se desactivan
// mientras se envía el voto (perderían el foco del teclado): es `useItemVote` quien ignora los clics repetidos.
const ItemActionBar = ({ item, className }) => {
  const { state, actions } = useItemVote(item);
  const hintId = useId();
  const isRated = state.score !== null;
  const isWanted = state.voteType === 'want';
  const isNotInterested = state.voteType === 'not_interested';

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
        {/* La API no convierte una nota en «La quiero» ni en «No me interesa»: primero hay que quitarla.
            Marcados, su texto dice el estado y no la acción («Quitar»), que contradiría a `aria-pressed`. */}
        <Button
          onClick={actions.handleToggleWant}
          aria-pressed={isWanted}
          disabled={isRated}
          variant="secondary"
          className={ACTION}
        >
          <ToggleContent
            isPressed={isWanted}
            off={{ label: 'La quiero', icon: BookmarkPlus }}
            on={{ label: VOTE_TYPE_BADGES.want.label, icon: BookmarkCheck }}
          />
        </Button>
        <Button
          onClick={actions.handleToggleNotInterested}
          aria-pressed={isNotInterested}
          disabled={isRated}
          variant="secondary"
          className={ACTION}
        >
          <ToggleContent
            isPressed={isNotInterested}
            off={{ label: 'No me interesa', icon: EyeOff }}
            on={{ label: VOTE_TYPE_BADGES.not_interested.label, icon: CircleCheck }}
          />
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
