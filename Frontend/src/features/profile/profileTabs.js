import { BarChart3, Dna, HeartHandshake, List, MonitorPlay, ShieldCheck, ThumbsUp, User } from 'lucide-react';

export const profileTabs = [
  { id: 'info', label: 'Información', icon: User },
  { id: 'proposals', label: 'Mis propuestas', icon: List },
  { id: 'votes', label: 'Historial de votos', icon: ThumbsUp },
  { id: 'stats', label: 'Estadísticas', icon: BarChart3 },
  { id: 'dna', label: 'Mi ADN', icon: Dna },
  { id: 'compare', label: 'Compara tus gustos', icon: HeartHandshake },
  { id: 'platforms', label: 'Plataformas', icon: MonitorPlay },
  { id: 'privacy', label: 'Privacidad', icon: ShieldCheck },
];

const PROFILE_DEFAULT_TAB = 'info';

// La pestaña por defecto vive en /profile para que el enlace del menú siga siendo el mismo.
export const getProfileTabPath = (tabId) => (tabId === PROFILE_DEFAULT_TAB ? '/profile' : `/profile/${tabId}`);

// Sin segmento se abre la pestaña por defecto; una pestaña desconocida devuelve null.
export const resolveProfileTab = (param = PROFILE_DEFAULT_TAB) => (
  profileTabs.some(({ id }) => id === param) ? param : null
);
