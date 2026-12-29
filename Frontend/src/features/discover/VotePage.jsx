import clsx from 'clsx';
// Componentes
import CommentBox from '../comments/CommentBox.jsx';
import VoteCard from '../votes/VoteCard.jsx';
import VoteActionButtons from './VoteActionButtons.jsx';
import VoteRatingStep from './VoteRatingStep.jsx';
import VoteInterestStep from './VoteInterestStep.jsx';
import VoteDoneStep from './VoteDoneStep.jsx';
import EmptyVoteState from "./EmptyVoteState.jsx";
import FeedbackState from "../../components/ui/FeedbackState.jsx";
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import ErrorPage from '../../components/ui/ErrorPage.jsx';
// Hooks
import { useVotePage, VOTE_STEPS } from './useVotePage.js';
import { formatCount } from '../../lib/formatters.js';

const VotePage = () => {
  const { state, actions } = useVotePage();
  const { item } = state;

  if (state.isLoading) {
    return (
      <div className="min-h-loading">
        <div className="flex min-h-state items-center justify-center">
          <FeedbackState
            isLoading
            description="Buscando el siguiente candidato..."
          />
        </div>
      </div>
    );
  }

  if (state.isNotFound) return <div className="min-h-loading"><ErrorPage /></div>;

  if (!item) return <div className="min-h-loading"><EmptyVoteState /></div>;

  const { remainingCount } = state;
  const counter = remainingCount !== null && (
    <>
      {remainingCount === 1 ? 'Queda 1' : `Quedan ${formatCount(remainingCount)}`}
      <span className="max-md:sr-only"> por descubrir</span>
    </>
  );

  return (
    <div className="min-h-loading">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-x-6">
        <p className="text-caption font-semibold uppercase tracking-wide text-kicker md:tracking-widest">
          Descubrir · {item.category?.name}
        </p>
        {/* En el móvil, los kudos están justo encima, en la cabecera: sin ellos aquí, el dial queda más arriba. */}
        <p className="flex items-center gap-2 text-caption text-ink-muted md:text-small">
          Cada voto suma kudos
          <KudosBadge value={state.kudos} className="max-md:hidden" />
        </p>
      </div>

      <div
        className={clsx(
          'transition-opacity duration-300',
          state.isBackgroundUpdating && !state.isDone && 'opacity-50',
          state.isBusy && 'pointer-events-none',
        )}
      >
        <VoteCard item={item} headingAs="h1">
          <section data-vote-question aria-live="polite" aria-label="Tu voto">
            {state.isDone && (
              <VoteDoneStep counter={counter} kudosAwarded={state.kudosAwarded} autoFocus={state.hasInteracted} />
            )}
            {!state.isDone && state.step === VOTE_STEPS.RATE && (
              // Al quitar la nota se monta de nuevo: el botón pulsado desaparece y el foco pasa a la pregunta.
              <VoteRatingStep
                key={state.savedRating}
                counter={counter}
                input={state.ratingInput}
                onConfirm={actions.handleConfirm}
                onUnknown={actions.handleUnknown}
                onRemove={state.savedRating !== null ? actions.handleRemove : undefined}
                isPending={state.isBusy}
                autoFocus={state.hasInteracted}
              />
            )}
            {!state.isDone && state.step === VOTE_STEPS.INTEREST && (
              <VoteInterestStep
                counter={counter}
                onWant={actions.handleWant}
                onNotInterested={actions.handleNotInterested}
                onBack={actions.handleBack}
                isPending={state.isBusy}
                autoFocus={state.hasInteracted}
              />
            )}
          </section>
        </VoteCard>

        <div className="mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
          <VoteActionButtons
            itemUrl={`/${state.categorySlug}/item/${item.id}`}
            showComments={state.showComments}
            onToggleComments={actions.toggleComments}
            commentsId="vote-comments"
          />
          {state.step === VOTE_STEPS.RATE && (
            <p className="hidden text-caption text-ink-muted md:block">
              Atajos: escribe la nota con los números, ajústala con las flechas y confírmala con Intro
            </p>
          )}
        </div>

        {state.showComments && (
          <div id="vote-comments" className="mt-6 border-t border-line pt-6">
            <CommentBox itemId={item.id} />
          </div>
        )}
      </div>
    </div>
  );
};

export default VotePage;
