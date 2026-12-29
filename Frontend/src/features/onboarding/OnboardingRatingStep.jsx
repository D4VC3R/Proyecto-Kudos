import { SearchX } from 'lucide-react';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import RatingInput from '../votes/RatingInput.jsx';
import VoteCard from '../votes/VoteCard.jsx';
import VoteStepHeader from '../votes/VoteStepHeader.jsx';
import Button from '../../components/ui/Button.jsx';
import { useOnboardingRating } from './useOnboardingRating.js';

// Paso de la votación rápida: un ítem cada vez, con el dial de la votación y sin paso anterior.
const OnboardingRatingStep = ({ comparisonCode, onNext }) => {
  const { state, actions } = useOnboardingRating({ comparisonCode, onNext });
  const { item } = state;

  if (state.isLoading) {
    return <FeedbackState isLoading description="Preparando las propuestas..." />;
  }

  if (state.isEmpty) {
    return (
      <FeedbackState
        icon={SearchX}
        title="No hay nada que valorar ahora"
        titleAs="h2"
        description={comparisonCode ? 'Puedes seguir desde la comparación.' : 'Podrás hacerlo cuando quieras en «Descubrir».'}
        actionText={comparisonCode ? 'Volver a la comparación' : 'Continuar'}
        onAction={onNext}
        customLayoutClass="rounded-md border border-line bg-surface p-8"
      />
    );
  }

  if (!item) return null;

  return (
    <VoteCard item={item} headingAs="h2">
      <VoteStepHeader counter={<span aria-live="polite">{`${state.index + 1} de ${state.total}`}</span>}>
        ¿Qué te ha parecido?
      </VoteStepHeader>
      <RatingInput input={state.ratingInput} onConfirm={actions.confirmRating} />
      <Button onClick={actions.skipItem} variant="secondary" isFullWidth className="mt-3">
        No lo conozco
      </Button>
    </VoteCard>
  );
};

export default OnboardingRatingStep;
