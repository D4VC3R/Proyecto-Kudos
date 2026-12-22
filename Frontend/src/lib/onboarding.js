// Onboarding: ruta, pasos y cuándo mostrarlo.
export const ONBOARDING_PATH = '/onboarding';

export const ONBOARDING_STEPS = {
  INTERESTS: 'interests',
  RATING: 'rating',
};

// Se muestra al entrar si la cuenta no tiene intereses. Sin el campo (respuesta antigua) no se muestra.
export const needsOnboarding = (user) =>
  Array.isArray(user?.interests) && user.interests.length === 0;
