import {Navigate, useParams} from 'react-router-dom';
import App from '../app/App.jsx';
import RequireGuest from './guards/RequireGuest.jsx';
import RequireAuth from './guards/RequireAuth.jsx';
import RequireAdmin from './guards/RequireAdmin.jsx';
import {RouteError} from '../app/AppErrorBoundary.jsx';
import {queryClient} from '../core/queryClient.js';
import {itemDetailLoader} from '../features/items/useItemQueries.js';

import HomePage from '../features/home/HomePage.jsx';
import CategoryPage from "../features/categories/CategoryPage.jsx";
import RankingPage from "../features/ranking/RankingPage.jsx";
import SearchPage from "../features/search/SearchPage.jsx";
import ListPage from "../features/lists/ListPage.jsx";
import PublicProfilePage from "../features/profile/PublicProfilePage.jsx";
import PersonPage from "../features/people/PersonPage.jsx";
import ComparisonPage from "../features/comparison/ComparisonPage.jsx";
import ExplorePage from "../features/categories/ExplorePage.jsx";
import ItemDetailPage from "../features/items/ItemDetailPage.jsx";
import ErrorPage from "../components/ui/ErrorPage.jsx";
import FeedbackState from '../components/ui/FeedbackState.jsx';
import {socialTabs} from '../components/layout/navigation.js';
import {LIKED_LISTS_PATH} from '../features/lists/lists.js';

const RouteFallback = () => <FeedbackState isLoading titleAs="p" title="Cargando…" customLayoutClass="min-h-loading"/>;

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
          {path: '/login', ...lazyPage(() => import('../features/auth/AuthPage.jsx'))},
          {path: '/register', ...lazyPage(() => import('../features/auth/AuthPage.jsx'))},
          {path: '/forgot-password', ...lazyPage(() => import('../features/auth/ForgotPasswordPage.jsx'))},
        ],
      },

      {path: '/ranking', element: <RankingPage/>},
      {path: '/buscar', element: <SearchPage/>},
      {path: '/listas/:slug', element: <ListPage/>},
      {path: '/u/:username', element: <PublicProfilePage/>},
      {path: '/persona/:slug', element: <PersonPage/>},
      {path: '/comparar/:code', element: <ComparisonPage/>},
      {path: '/como-funciona', ...lazyPage(() => import('../features/guide/HowItWorksPage.jsx'))},
      {path: '/privacidad', ...lazyPage(() => import('../features/legal/PrivacyPage.jsx'))},
      {path: '/aviso-legal', ...lazyPage(() => import('../features/legal/LegalNoticePage.jsx'))},
      {path: '/:categorySlug', element: <CategoryPage/>},
      {path: '/:categorySlug/vote', element: <LegacyVoteRedirect/>},
      {path: '/:categorySlug/explore', element: <ExplorePage/>},
      {
        path: '/:categorySlug/item/:itemId',
        element: <ItemDetailPage/>,
        loader: itemDetailLoader(queryClient),
        HydrateFallback: RouteFallback,
      },

      {path: '/forbidden', ...lazyPage(() => import('../features/auth/ForbiddenPage.jsx'))},
      // Páginas retiradas: sus enlaces siguen en los correos que se enviaron.
      {path: '/verify-email', element: <Navigate to="/login" replace/>},
      {path: '/password-reset/:token', element: <Navigate to="/login" replace/>},

      {
        element: <RequireAuth/>,
        children: [
          {path: '/profile/:tab?', ...lazyPage(() => import('../features/profile/ProfilePage.jsx'))},
          {path: '/wishlist', ...lazyPage(() => import('../features/wishlist/WishlistPage.jsx'))},
          {
            ...lazyPage(() => import('../features/lists/MyListsLayout.jsx')),
            children: [
              {path: '/mis-listas', ...lazyPage(() => import('../features/lists/MyListsPage.jsx'))},
              {path: LIKED_LISTS_PATH, ...lazyPage(() => import('../features/lists/LikedListsPage.jsx'))},
            ],
          },
          {path: '/mis-listas/:listId', ...lazyPage(() => import('../features/lists/MyListEditPage.jsx'))},
          {path: '/onboarding', ...lazyPage(() => import('../features/onboarding/OnboardingPage.jsx'))},
          {path: '/importar', ...lazyPage(() => import('../features/imports/ImportPage.jsx'))},
          {path: '/importar/tmdb', ...lazyPage(() => import('../features/imports/TmdbReturnPage.jsx'))},
          {path: '/tus-kudos', ...lazyPage(() => import('../features/rewards/KudosPage.jsx'))},
          {path: '/gente', element: <Navigate to={socialTabs[0].to} replace/>},
          {
            ...lazyPage(() => import('../components/layout/SocialLayout.jsx')),
            children: [
              {path: '/almas-gemelas', ...lazyPage(() => import('../features/soulmates/SoulmatesPage.jsx'))},
              {path: '/conexiones', ...lazyPage(() => import('../features/connections/ConnectionsPage.jsx'))},
              {path: '/conexiones/:partnerId/que-vemos-juntos', ...lazyPage(() => import('../features/connections/WatchTogetherPage.jsx'))},
              // Una sola ruta: al abrir una conversación, la lista sigue montada.
              {path: '/mensajes/:partnerId?', ...lazyPage(() => import('../features/chat/MessagesPage.jsx'))},
              {path: '/siguiendo', ...lazyPage(() => import('../features/follows/ActivityPage.jsx'))},
              {path: '/profile/compare', ...lazyPage(() => import('../features/comparison/ComparisonLinkPage.jsx'))},
            ],
          },
          {path: '/my-proposals', element: <Navigate to="/profile/proposals" replace/>},
          {path: '/:categorySlug/proposals/new', ...lazyPage(() => import('../features/proposals/NewProposalPage.jsx'))},
          {
            path: '/:categorySlug/proposals/:proposalId/edit',
            ...lazyPage(() => import('../features/proposals/NewProposalPage.jsx'), {isEdit: true}),
          },
          {path: '/descubrir', ...lazyPage(() => import('../features/discover/DiscoverPage.jsx'))},
          {path: '/:categorySlug/descubrir', ...lazyPage(() => import('../features/discover/VotePage.jsx'))},

          {
            element: <RequireAdmin/>,
            children: [{
              path: '/admin',
              ...lazyPage(() => import('../features/admin/AdminLayout.jsx')),
              children: [
                {index: true, element: <Navigate to="/admin/users" replace/>},
                {path: 'users', ...lazyPage(() => import('../features/admin/users/AdminUsersPage.jsx'))},
                {path: 'users/:userId', ...lazyPage(() => import('../features/admin/users/AdminUserDetailPage.jsx'))},
                {path: 'categories', ...lazyPage(() => import('../features/admin/categories/AdminCategoriesPage.jsx'))},
                {path: 'items', ...lazyPage(() => import('../features/admin/items/AdminItemsPage.jsx'))},
                {path: 'proposals', ...lazyPage(() => import('../features/admin/proposals/AdminProposalsPage.jsx'))},
                {path: 'lists', ...lazyPage(() => import('../features/admin/lists/AdminListsPage.jsx'))},
                {path: 'lists/:listId', ...lazyPage(() => import('../features/admin/lists/AdminListDetailPage.jsx'))},
                {path: 'reports', ...lazyPage(() => import('../features/admin/reports/AdminReportsPage.jsx'))},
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
