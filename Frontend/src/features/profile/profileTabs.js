import { BarChart3, Dna, List, Settings, ThumbsUp, User } from 'lucide-react';

export const profileTabs = [
  { id: 'info', label: 'Información', icon: User },
  { id: 'proposals', label: 'Mis propuestas', icon: List },
  { id: 'votes', label: 'Historial de votos', icon: ThumbsUp },
  { id: 'stats', label: 'Estadísticas', icon: BarChart3 },
  { id: 'dna', label: 'Mi ADN', icon: Dna },
  { id: 'settings', label: 'Ajustes', icon: Settings },
];

const PROFILE_DEFAULT_TAB = 'info';

// La pestaña por defecto vive en /profile para que el enlace del menú siga siendo el mismo.
export const getProfileTabPath = (tabId) => (tabId === PROFILE_DEFAULT_TAB ? '/profile' : `/profile/${tabId}`);

// Sin segmento se abre la pestaña por defecto; una pestaña desconocida devuelve null.
export const resolveProfileTab = (param = PROFILE_DEFAULT_TAB) => (
  profileTabs.some(({ id }) => id === param) ? param : null
);

// Secciones de «Ajustes» que antes eran pestañas: sus enlaces antiguos (`/profile/privacy`) llevan a su sitio.
const FORMER_TABS = ['platforms', 'privacy'];

export const getSettingsPath = (section) => `${getProfileTabPath('settings')}#${section}`;

// Adónde lleva una pestaña que no existe.
export const getProfileRedirect = (param) => (FORMER_TABS.includes(param) ? getSettingsPath(param) : '/profile');
