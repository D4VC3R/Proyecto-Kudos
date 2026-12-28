import { useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { selectUserId, useSessionStore } from '../../store/useSessionStore.js';
import { getReturnPath } from '../../lib/authRedirect.js';
import { getComparisonCode } from '../comparison/comparison.js';
import {
  buildStepPath, getNextStep, getSteps, ONBOARDING_PATH, ONBOARDING_STEPS, readProgress, saveProgress,
} from './onboarding.js';

/**
 * Lógica de la página de onboarding: en qué paso está y cuál es el siguiente. Lo de cada paso está en el suyo.
 *
 * - El paso va en la URL (`?step=`), así que Atrás y recargar funcionan. Sin él, se sigue donde se dejó.
 * - Al terminar se vuelve a la página desde la que se fue a entrar.
 */
export const useOnboardingPage = () => {
  const navigate = useNavigate();
  const location = useLocation();
  const [searchParams] = useSearchParams();
  const userId = useSessionStore(selectUserId);
  const isPending = useSessionStore((s) => s.onboardingPending);
  const setOnboardingPending = useSessionStore((s) => s.setOnboardingPending);
  const [progress] = useState(() => readProgress(userId));

  // Al volver de TMDB se ha perdido, y si la sesión caducó a medias es el propio onboarding: vale el guardado.
  const linkFrom = location.state?.from;
  const isResuming = !linkFrom || linkFrom.pathname === ONBOARDING_PATH;
  const from = isResuming ? progress?.from : linkFrom;
  const comparisonCode = getComparisonCode(from);

  // El paso guardado es del recorrido de entonces: si se llega desde otra página, no decide el de ahora.
  const steps = getSteps(comparisonCode !== null, searchParams.get('step') ?? (isResuming ? progress?.step : null));
  const step = steps.find((candidate) => candidate === searchParams.get('step')) ?? null;
  const startStep = isPending && steps.includes(progress?.step) ? progress.step : steps[0];

  useEffect(() => {
    if (!step || !isPending) return;
    saveProgress(userId, { step, from });
    if (step === ONBOARDING_STEPS.SUMMARY) setOnboardingPending(false);
  }, [step, isPending, userId, from, setOnboardingPending]);

  // El paso anterior desaparece con el botón pulsado: el foco va al título del nuevo, que así se anuncia.
  const titleRef = useRef(null);
  useEffect(() => {
    titleRef.current?.focus({ preventScroll: true });
  }, [step]);

  const leave = () => {
    saveProgress(userId, { step: ONBOARDING_STEPS.SUMMARY });
    setOnboardingPending(false);
    // Lo usa la comparación, para decir dónde está lo que ese recorrido no enseña.
    navigate(getReturnPath(from), { replace: true, state: { isFromOnboarding: true } });
  };

  const next = (hasDna) => {
    const nextStep = getNextStep(steps, step, hasDna);
    if (nextStep) navigate(buildStepPath(nextStep), { state: { from } });
    else leave();
  };

  return {
    state: {
      step,
      position: steps.indexOf(step) + 1,
      total: steps.length,
      startPath: buildStepPath(startStep),
      linkState: { from },
      comparisonCode,
    },
    actions: { next, leave },
    refs: { titleRef },
  };
};
