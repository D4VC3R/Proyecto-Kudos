// Onboarding: ruta, pasos, cuándo mostrarlo y por dónde se iba.
export const ONBOARDING_PATH = '/onboarding';

export const ONBOARDING_STEPS = {
  INTERESTS: 'interests',
  IMPORT: 'import',
  RATING: 'rating',
  SOCIAL: 'social',
  SUMMARY: 'summary',
};

const { INTERESTS, IMPORT, RATING, SOCIAL, SUMMARY } = ONBOARDING_STEPS;

const ALL_STEPS = [INTERESTS, IMPORT, RATING, SOCIAL, SUMMARY];
const COMPARING_STEPS = [INTERESTS, RATING];

// Desde un enlace de comparación solo están los pasos que hacen falta para comparar, salvo que se pida uno de los otros.
export const getSteps = (isComparing, requestedStep) =>
  (isComparing && (!requestedStep || COMPARING_STEPS.includes(requestedStep)) ? COMPARING_STEPS : ALL_STEPS);

// Quien ya tiene títulos suficientes para su ADN no pasa por la votación rápida. `null` si no queda ningún paso.
export const getNextStep = (steps, step, hasDna) =>
  steps.slice(steps.indexOf(step) + 1).find((next) => !(next === RATING && hasDna)) ?? null;

export const buildStepPath = (step) => `${ONBOARDING_PATH}?step=${step}`;

/**
 * Se muestra al entrar si se dejó a medias en este navegador o, si aquí no se empezó, si la cuenta no tiene intereses.
 * Sin el campo (respuesta antigua) no se muestra.
 */
export const needsOnboarding = (user, progress) => {
  if (progress) return progress.step !== SUMMARY;
  return Array.isArray(user?.interests) && user.interests.length === 0;
};

// Por dónde va cada cuenta: `{ [userId]: { step, from } }`, con la página desde la que se fue a entrar. En el resumen ya
// está hecho.
const STORAGE_KEY = 'kudos.onboarding';

const readAll = () => {
  try {
    return JSON.parse(localStorage.getItem(STORAGE_KEY)) ?? {};
  } catch {
    return {};
  }
};

export const readProgress = (userId) => readAll()[userId] ?? null;

export const saveProgress = (userId, progress) => {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({ ...readAll(), [userId]: progress }));
  } catch {
    // Sin almacenamiento se puede hacer igual, pero al volver empieza por el principio.
  }
};
