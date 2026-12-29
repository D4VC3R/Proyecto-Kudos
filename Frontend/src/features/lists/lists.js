/** La pestaña «Me gustan» de «Mis listas». */
export const LIKED_LISTS_PATH = '/mis-listas/me-gustan';

// Listas de usuario. Los límites de longitud coinciden con los del backend.
// El máximo de listas llega en el `meta` del listado; este vale mientras carga.
export const DEFAULT_MAX_LISTS = 50;
export const LIST_TITLE_MAX_LENGTH = 120;
export const LIST_DESCRIPTION_MAX_LENGTH = 2000;
export const LIST_NOTE_MAX_LENGTH = 280;

export const LIST_VISIBILITY_OPTIONS = [
  { value: 'private', label: 'Privada', description: 'Solo la ves tú.' },
  { value: 'unlisted', label: 'No listada', description: 'La ve quien tenga el enlace, pero no aparece en los listados.' },
  { value: 'public', label: 'Pública', description: 'Cualquiera puede verla.' },
];

export const LIST_VISIBILITY_LABELS = Object.fromEntries(LIST_VISIBILITY_OPTIONS.map(({ value, label }) => [value, label]));
