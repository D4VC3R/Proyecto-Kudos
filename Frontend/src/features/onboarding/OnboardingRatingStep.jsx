import { SearchX } from 'lucide-react';
import ItemHeading from '../items/ItemHeading.jsx';
import OnboardingItemAbout from './OnboardingItemAbout.jsx';
import OnboardingItemImage from './OnboardingItemImage.jsx';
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
    <div className="grid gap-6 rounded-md border border-line bg-surface p-4 md:grid-cols-rate md:p-6 lg:grid-cols-rate-lg lg:gap-y-4 xl:gap-x-8">
      {/* En el móvil van uno al lado del otro, para que el dial quede más arriba. El alto no depende de la imagen: al
          cambiar de título, el dial sigue en su sitio. */}
      <div key={item.id} className="flex min-h-40 min-w-0 flex-row-reverse justify-end gap-4 md:flex-col md:justify-start lg:contents">
        <AnimatedItem className="min-w-0 lg:col-span-2">
          <ItemHeading item={item} as="h2" className="text-h2" />
        </AnimatedItem>
        <AnimatedItem className="h-40 max-w-1/2 shrink-0 md:h-90 md:max-w-full lg:max-w-60 xl:max-w-110">
          <OnboardingItemImage item={item} />
        </AnimatedItem>
      </div>

      {/* Fuera de lo que se anima: si se montara de nuevo con cada ítem, perdería el foco. */}
      <div className="min-w-0 border-line md:border-l md:pl-6 lg:col-start-3 lg:row-span-2 lg:row-start-1 xl:pl-8">
        <div className="mx-auto max-w-sm">
          {/* En el móvil van en la misma línea, más pequeños para que quepa «10 de 10» a 320 px: si saltara, el dial bajaría. */}
          <div className="flex flex-row-reverse flex-wrap items-baseline justify-between md:block">
            <p aria-live="polite" className="text-caption font-semibold uppercase tracking-wide text-kicker md:mb-2 md:tracking-widest">
              {state.index + 1} de {state.total}
            </p>
            <VoteStepTitle className="max-md:text-xl">¿Qué te ha parecido?</VoteStepTitle>
          </div>
          <RatingInput input={state.ratingInput} onConfirm={actions.confirmRating} />
          <Button onClick={actions.skipItem} variant="secondary" isFullWidth className="mt-3">
            No lo conozco
          </Button>
        </div>
      </div>

      <AnimatedItem key={`about-${item.id}`} className="min-w-0 md:col-span-2 lg:col-span-1 lg:col-start-2 lg:row-start-2">
        <OnboardingItemAbout item={item} />
      </AnimatedItem>
    </div>
  );
};

export default OnboardingRatingStep;
