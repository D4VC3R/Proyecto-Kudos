import { Link } from 'react-router-dom';
import { Check } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import OnboardingPlatforms from './OnboardingPlatforms.jsx';
import { useOnboardingInterests } from './useOnboardingInterests.js';

// Paso de los intereses: rejilla de categorías y, con películas o series, las plataformas donde se ven.
const OnboardingInterestsStep = ({ isComparing, onNext, onLeave }) => {
  const { state, actions } = useOnboardingInterests({ isComparing, onNext, onLeave });
  const { categories, selectedSlugs, isSaving } = state;

  if (state.isLoading) {
    return <FeedbackState isLoading description="Cargando las temáticas..." />;
  }

  return (
    <form onSubmit={actions.submit} className="flex flex-col gap-6">
      <div role="group" aria-label="Temáticas" className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        {categories.map((category) => {
          const isSelected = selectedSlugs.includes(category.slug);
          return (
            <Button
              key={category.slug}
              onClick={() => actions.toggleCategory(category.slug)}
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

      {!isComparing && state.hasVideo && <OnboardingPlatforms />}

      <div className="flex flex-col gap-2">
        <Button type="submit" size="lg" isFullWidth disabled={selectedSlugs.length === 0} isLoading={isSaving}>
          Continuar
        </Button>
        <Button onClick={actions.skip} variant="ghost" isFullWidth disabled={isSaving}>
          Saltar
        </Button>
        {isComparing && (
          <Button as={Link} to="/importar" variant="link" className="min-h-11 self-center">
            Ya tengo mis notas en otro sitio
          </Button>
        )}
      </div>
    </form>
  );
};

export default OnboardingInterestsStep;
