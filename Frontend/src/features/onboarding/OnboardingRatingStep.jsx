import React from 'react';
import ItemDetailPoster from '../items/ItemDetailPoster.jsx';
import AnimatedItem from '../../components/ui/AnimatedItem.jsx';
import RatingInput from '../votes/RatingInput.jsx';
import VoteStepTitle from '../discover/VoteStepTitle.jsx';
import Button from '../../components/ui/Button.jsx';

// Paso 2 del onboarding: un ítem cada vez, con el dial de la votación y sin paso anterior.
const OnboardingRatingStep = ({ item, index, total, ratingInput, onConfirm, onSkipItem, onSkip }) => {
  return (
    <div data-onboarding-rating className="rounded-md border border-line bg-surface p-4 md:p-6">
      <p aria-live="polite" className="mb-4 text-caption font-semibold uppercase tracking-widest text-kicker">
        {index + 1} de {total}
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
          <VoteStepTitle autoFocus>¿Qué te ha parecido?</VoteStepTitle>
          <RatingInput input={ratingInput} onConfirm={onConfirm} />

          <div className="mt-4 flex flex-col gap-2 sm:flex-row">
            <Button onClick={onSkipItem} variant="secondary">
              No lo conozco
            </Button>
            <Button onClick={onSkip} variant="ghost">
              Saltar
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default OnboardingRatingStep;
