export const PROFILE_DEFAULT_TAB = 'info';

// La pestaña por defecto vive en /profile para que el enlace del menú siga siendo el mismo.
export const getProfileTabPath = (tabId) => (tabId === PROFILE_DEFAULT_TAB ? '/profile' : `/profile/${tabId}`);

// Sin segmento se abre la pestaña por defecto; una pestaña desconocida devuelve null.
export const resolveProfileTab = (param, validIds) => {
  if (param === undefined || param === '') return PROFILE_DEFAULT_TAB;
  return validIds.includes(param) ? param : null;
};
