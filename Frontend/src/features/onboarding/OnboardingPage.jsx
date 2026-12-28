import clsx from 'clsx';
import { Navigate } from 'react-router-dom';
// Componentes
import Button from '../../components/ui/Button.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import ProgressBar from '../../components/ui/ProgressBar.jsx';
import FadeUp from '../../components/ui/FadeUp.jsx';
import OnboardingInterestsStep from './OnboardingInterestsStep.jsx';
import OnboardingImportStep from './OnboardingImportStep.jsx';
import OnboardingRatingStep from './OnboardingRatingStep.jsx';
import OnboardingSocialStep from './OnboardingSocialStep.jsx';
import OnboardingSummaryStep from './OnboardingSummaryStep.jsx';
// Hooks
import { useOnboardingPage } from './useOnboardingPage.js';
import { ONBOARDING_STEPS } from './onboarding.js';

const { INTERESTS, IMPORT, RATING, SOCIAL, SUMMARY } = ONBOARDING_STEPS;

const HEADERS = {
  [INTERESTS]: {
    title: '¿Qué te',
    highlight: 'interesa?',
    subtitle: 'Elige una o varias temáticas para empezar.',
  },
  [IMPORT]: {
    title: 'Trae',
    highlight: 'tus notas',
    subtitle: 'Si ya valoras lo que ves o juegas en otra web, no hace falta empezar de cero.',
  },
  [RATING]: {
    title: 'Valora',
    highlight: 'lo que conozcas',
    subtitle: 'Puntúa lo que hayas visto o jugado; si no lo conoces, pasa al siguiente.',
  },
  [SOCIAL]: {
    title: 'Decide',
    highlight: 'qué compartes',
    subtitle: 'Estas funciones empiezan desactivadas. Activa solo las que quieras; podrás cambiarlo en Ajustes.',
  },
  [SUMMARY]: {
    title: 'Dónde está',
    highlight: 'cada cosa',
    subtitle: 'Para que lo encuentres cuando te haga falta.',
  },
};

// Onboarding: deja Kudos al gusto de cada cual al entrar por primera vez. Todos los pasos se pueden saltar.
const OnboardingPage = () => {
  const { state, actions, refs } = useOnboardingPage();
  const { step, comparisonCode } = state;

  if (!step) return <Navigate to={state.startPath} state={state.linkState} replace />;

  return (
    <div className="flex w-full flex-col gap-8">
      <div className="flex flex-col gap-4">
        {/* Con `key`, el título es otro en cada paso: si el foco ya estaba en él, también se anuncia el nuevo. */}
        <PageHeader key={step} titleRef={refs.titleRef} kicker={`Paso ${state.position} de ${state.total}`} {...HEADERS[step]} />
        <div className="flex items-center gap-4">
          <ProgressBar value={state.position} max={state.total} aria-label="Progreso" />
          {/* Junto al progreso y no junto al dial: allí parecería que pasa de título. */}
          {step === RATING && (
            <Button onClick={actions.next} variant="link" className="-my-4 min-h-11 shrink-0 text-small">Saltar este paso</Button>
          )}
        </div>
      </div>

      <FadeUp key={step} className={clsx('flex w-full flex-col', step !== RATING && 'max-w-3xl')}>
        {step === INTERESTS && (
          <OnboardingInterestsStep isComparing={comparisonCode !== null} onNext={actions.next} onLeave={actions.leave} />
        )}
        {step === IMPORT && <OnboardingImportStep onNext={actions.next} />}
        {step === RATING && <OnboardingRatingStep comparisonCode={comparisonCode} onNext={actions.next} />}
        {step === SOCIAL && <OnboardingSocialStep onNext={actions.next} />}
        {step === SUMMARY && <OnboardingSummaryStep onFinish={actions.leave} />}
      </FadeUp>
    </div>
  );
};

export default OnboardingPage;
