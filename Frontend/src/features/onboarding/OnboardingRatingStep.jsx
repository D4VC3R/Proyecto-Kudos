import { SearchX } from 'lucide-react';
import ItemDetailPoster from '../items/ItemDetailPoster.jsx';
import AnimatedItem from '../../components/ui/AnimatedItem.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import RatingInput from '../votes/RatingInput.jsx';
import VoteStepTitle from '../discover/VoteStepTitle.jsx';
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
    <div data-onboarding-rating className="rounded-md border border-line bg-surface p-4 md:p-6">
      <p aria-live="polite" className="mb-4 text-caption font-semibold uppercase tracking-widest text-kicker">
        {state.index + 1} de {state.total}
      </p>

      <div className="grid w-full gap-6 md:grid-cols-vote md:items-start md:gap-8">
        <div>
          <AnimatedItem key={item.id}>
            <div className="w-full">
              <ItemDetailPoster item={item} showCredit={false} />
              {item.category?.name && (
                <p className="mt-3 text-caption font-semibold uppercase tracking-widest text-kicker">{item.category.name}</p>
              )}
              <h2 className="mt-1 font-display text-h2 text-ink">{item.name}</h2>
            </div>
          </AnimatedItem>
        </div>

        {/* Fuera del ítem animado: si se montara de nuevo con cada ítem, perdería el foco. */}
        <div className="min-w-0">
          <VoteStepTitle>¿Qué te ha parecido?</VoteStepTitle>
          <RatingInput input={state.ratingInput} onConfirm={actions.confirmRating} />

          <div className="mt-4 flex flex-col gap-2 sm:flex-row">
            <Button onClick={actions.skipItem} variant="secondary">
              No lo conozco
            </Button>
            <Button onClick={onNext} variant="ghost">
              Saltar
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default OnboardingRatingStep;
