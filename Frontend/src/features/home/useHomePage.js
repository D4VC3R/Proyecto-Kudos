import { useHome } from './useHomeQueries';
import { useUserRanking } from '../profile/useUserQueries';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { SITE_DESCRIPTION, SITE_TITLE } from '../../lib/site.js';
import { getForYouRows } from './home.js';

// Portada: «Para ti» (o populares sin sesión), banda del ranking, novedades, listas destacadas, mejor valorados y
// accesos a las categorías.
export const useHomePage = () => {
  useDocumentMeta({ title: SITE_TITLE, description: SITE_DESCRIPTION });
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const { data, isLoading, isError, isFetching } = useHome();
  const { data: rankingResponse } = useUserRanking(1);

  const categories = data?.categories ?? [];
  const newReleases = data?.new_releases ?? [];
  const editorialLists = data?.editorial_lists ?? [];
  const topRated = data?.top_rated ?? [];

  const forYouRows = getForYouRows(data?.for_you?.groups);

  // Banda del ranking: es global y público, y `my_position` solo viene con sesión. No es imprescindible: si falla, la
  // banda no sale.
  const myPosition = rankingResponse?.meta?.my_position ?? null;
  const podium = (rankingResponse?.data?.top_page ?? []).slice(0, 3)
    .map((user) => ({ ...user, isMe: user.id === myPosition?.user_id }));

  // Fecha larga del día, el "kicker" del titular; con sesión se presenta como su diario.
  const today = new Intl.DateTimeFormat('es-ES', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date());

  const isEmpty = !forYouRows.length && !newReleases.length && !editorialLists.length && !topRated.length;

  return {
    state: {
      categories,
      newReleases,
      editorialLists,
      topRated,
      forYouTitle: isAuthenticated ? 'Para ti' : 'Populares',
      forYouRows,
      ranking: { podium, position: myPosition },
      isAuthenticated,
      heroKicker: isAuthenticated ? `Tu diario · ${today}` : today,
      isLoading,
      isError,
      isBackgroundUpdating: isFetching && !isLoading,
      isEmpty,
    },
  };
};
