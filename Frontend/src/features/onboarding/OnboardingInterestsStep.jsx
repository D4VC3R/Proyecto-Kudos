import React from 'react';
import { Link } from 'react-router-dom';
import { Check, Loader2 } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';

// Paso 1 del onboarding: rejilla de categorías para elegir los intereses.
const OnboardingInterestsStep = ({ categories, selectedSlugs, onToggle, onContinue, onSkip, isLoading, isSaving, canSkipRating, importLinkState }) => {
  if (isLoading) {
    return <FeedbackState icon={Loader2} isLoading description="Cargando las temáticas..." />;
  }

  return (
    <div className="flex flex-col gap-6">
      <div role="group" aria-label="Temáticas" className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        {categories.map((category) => {
          const isSelected = selectedSlugs.includes(category.slug);
          return (
            <Button
              key={category.slug}
              onClick={() => onToggle(category.slug)}
              variant="secondary"
              size="lg"
              aria-pressed={isSelected}
              icon={isSelected ? Check : undefined}
              className="justify-start"
              disabled={isSaving}
            >
              {category.name}
            </Button>
          );
        })}
      </div>

      <div className="flex flex-col gap-2">
        <Button
          onClick={onContinue}
          variant="primary"
          size="lg"
          isFullWidth
          disabled={selectedSlugs.length === 0}
          isLoading={isSaving}
        >
          {canSkipRating ? 'Terminar' : 'Continuar'}
        </Button>
        <Button onClick={onSkip} variant="ghost" isFullWidth disabled={isSaving}>
          Saltar
        </Button>
        <Button as={Link} to="/importar" state={importLinkState} variant="link" className="min-h-11 self-center">
          Ya tengo mis notas en otro sitio
        </Button>
      </div>
    </div>
  );
};

export default OnboardingInterestsStep;
