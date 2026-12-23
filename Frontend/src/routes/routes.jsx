import {Loader2} from 'lucide-react';
import {Navigate, useParams} from 'react-router-dom';
import App from '../App.jsx';
import RequireGuest from './guards/RequireGuest.jsx';
import RequireAuth from './guards/RequireAuth.jsx';
import RequireAdmin from './guards/RequireAdmin.jsx';
import {RouteError} from '../core/AppErrorBoundary.jsx';
import {queryClient} from '../core/queryClient.js';
import {itemDetailLoader} from '../hooks/items/useItemQueries.js';

import HomePage from '../pages/HomePage.jsx';
import CategoryPage from "../pages/CategoryPage.jsx";
import RankingPage from "../pages/RankingPage.jsx";
import SearchPage from "../pages/SearchPage.jsx";
import ListPage from "../pages/ListPage.jsx";
import PublicProfilePage from "../pages/PublicProfilePage.jsx";
import ComparisonPage from "../pages/ComparisonPage.jsx";
import ExplorePage from "../pages/ExplorePage.jsx";
import ItemDetailPage from "../pages/ItemDetailPage.jsx";
import ErrorPage from "../pages/ErrorPage.jsx";
import FeedbackState from '../components/ui/FeedbackState.jsx';

const RouteFallback = () => <FeedbackState icon={Loader2} isLoading titleAs="p" title="Cargando…" customLayoutClass="min-h-loading"/>;

// Las páginas que visita poca gente o solo quien tiene sesión se cargan bajo demanda: aligera el chunk inicial y la
// primera carga. Al navegar, el router baja su código antes de cambiar de página (mientras, sigue la anterior); si se
// entra directamente por una, la cabecera y el pie salen enseguida y en su lugar va el estado de carga
// (`HydrateFallback`). Las públicas van en el chunk inicial porque son por donde se entra (enlaces compartidos y
// buscadores): perezosas, su código se pediría después del principal y retrasaría la llamada a la API y el LCP. La
// ficha, además, tiene que pintar su póster en el mismo render que la transición desde la tarjeta.
const lazyPage = (load, props = {}) => ({
  lazy: async () => {
    const {default: Page} = await load();
    return {element: <Page {...props}/>};
  },
  HydrateFallback: RouteFallback,
});

// La cola de descubrimiento se llamaba `/vote`: los enlaces y marcadores viejos siguen llegando a ella.
const LegacyVoteRedirect = () => {
  const {categorySlug} = useParams();
  return <Navigate to={`/${categorySlug}/descubrir`} replace/>;
};

/**
 * Rutas del router de datos (`createBrowserRouter` en `main.jsx`). `App` es la ruta raíz: la cabecera, el pie y los
 * elementos globales, con la página en su `<Outlet>`. Los guardas son rutas de *layout* sin `path`.
 */
export const routes = [
  {
    element: <App/>,
    errorElement: <RouteError/>,
    children: [
      {path: '/', element: <HomePage/>},

      {
        element: <RequireGuest/>,
        children: [
          {path: '/login', ...lazyPage(() => import('../pages/auth/AuthPage.jsx'))},
          {path: '/register', ...lazyPage(() => import('../pages/auth/AuthPage.jsx'))},
          {path: '/forgot-password', ...lazyPage(() => import('../pages/auth/ForgotPasswordPage.jsx'))},
        ],
      },

      {path: '/ranking', element: <RankingPage/>},
      {path: '/buscar', element: <SearchPage/>},
      {path: '/listas/:slug', element: <ListPage/>},
      {path: '/u/:username', element: <PublicProfilePage/>},
      {path: '/comparar/:code', element: <ComparisonPage/>},
      {path: '/privacidad', ...lazyPage(() => import('../pages/legal/PrivacyPage.jsx'))},
      {path: '/aviso-legal', ...lazyPage(() => import('../pages/legal/LegalNoticePage.jsx'))},
      {path: '/:categorySlug', element: <CategoryPage/>},
      {path: '/:categorySlug/vote', element: <LegacyVoteRedirect/>},
      {path: '/:categorySlug/explore', element: <ExplorePage/>},
      {
        path: '/:categorySlug/item/:itemId',
        element: <ItemDetailPage/>,
        loader: itemDetailLoader(queryClient),
        HydrateFallback: RouteFallback,
      },

      {path: '/forbidden', ...lazyPage(() => import('../pages/auth/ForbiddenPage.jsx'))},
      // Páginas retiradas: sus enlaces siguen en los correos que se enviaron.
      {path: '/verify-email', element: <Navigate to="/login" replace/>},
      {path: '/password-reset/:token', element: <Navigate to="/login" replace/>},

      {
        element: <RequireAuth/>,
        children: [
          {path: '/profile/:tab?', ...lazyPage(() => import('../pages/profile/ProfilePage.jsx'))},
          {path: '/wishlist', ...lazyPage(() => import('../pages/WishlistPage.jsx'))},
          {path: '/mis-listas', ...lazyPage(() => import('../pages/MyListsPage.jsx'))},
          {path: '/mis-listas/:listId', ...lazyPage(() => import('../pages/MyListEditPage.jsx'))},
          {path: '/onboarding', ...lazyPage(() => import('../pages/OnboardingPage.jsx'))},
          {path: '/importar', ...lazyPage(() => import('../pages/ImportPage.jsx'))},
          {path: '/importar/tmdb', ...lazyPage(() => import('../pages/TmdbReturnPage.jsx'))},
          {path: '/almas-gemelas', ...lazyPage(() => import('../pages/SoulmatesPage.jsx'))},
          {path: '/siguiendo', ...lazyPage(() => import('../pages/ActivityPage.jsx'))},
          {path: '/conexiones', ...lazyPage(() => import('../pages/ConnectionsPage.jsx'))},
          {path: '/conexiones/:partnerId/que-vemos-juntos', ...lazyPage(() => import('../pages/WatchTogetherPage.jsx'))},
          // Una sola ruta: al abrir una conversación, la lista sigue montada.
          {path: '/mensajes/:partnerId?', ...lazyPage(() => import('../pages/MessagesPage.jsx'))},
          {path: '/my-proposals', element: <Navigate to="/profile/proposals" replace/>},
          {path: '/:categorySlug/proposals/new', ...lazyPage(() => import('../pages/NewProposalPage.jsx'))},
          {
            path: '/:categorySlug/proposals/:proposalId/edit',
            ...lazyPage(() => import('../pages/NewProposalPage.jsx'), {isEdit: true}),
          },
          {path: '/descubrir', ...lazyPage(() => import('../pages/DiscoverPage.jsx'))},
          {path: '/:categorySlug/descubrir', ...lazyPage(() => import('../pages/VotePage.jsx'))},

          {
            element: <RequireAdmin/>,
            children: [{
              path: '/admin',
              ...lazyPage(() => import('../pages/admin/AdminLayout.jsx')),
              children: [
                {path: 'users', ...lazyPage(() => import('../pages/admin/AdminUsers.jsx'))},
                {path: 'users/:userId', ...lazyPage(() => import('../pages/admin/AdminUserDetail.jsx'))},
                {path: 'categories', ...lazyPage(() => import('../pages/admin/AdminCategories.jsx'))},
                {path: 'items', ...lazyPage(() => import('../pages/admin/AdminItems.jsx'))},
                {path: 'proposals', ...lazyPage(() => import('../pages/admin/AdminProposals.jsx'))},
                {path: 'lists', ...lazyPage(() => import('../pages/admin/AdminLists.jsx'))},
                {path: 'lists/:listId', ...lazyPage(() => import('../pages/admin/AdminListDetail.jsx'))},
                {path: 'reports', ...lazyPage(() => import('../pages/admin/AdminReports.jsx'))},
              ],
            }],
          },
        ],
      },

      {path: '/404', element: <ErrorPage/>},
      {path: '*', element: <Navigate to="/404" replace/>},
    ],
  },
];
