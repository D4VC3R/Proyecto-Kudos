import {lazy, Suspense} from 'react';
import {Loader2} from 'lucide-react';
import {Navigate, Route, Routes} from 'react-router-dom';
import RequireGuest from './guards/RequireGuest.jsx';
import RequireAuth from './guards/RequireAuth.jsx';
import RequireVerified from './guards/RequireVerified.jsx';
import RequireAdmin from './guards/RequireAdmin.jsx';

import HomePage from '../pages/HomePage.jsx';
import CategoryPage from "../pages/CategoryPage.jsx";
import RankingPage from "../pages/RankingPage.jsx";
import SearchPage from "../pages/SearchPage.jsx";
import ListPage from "../pages/ListPage.jsx";
import PublicProfilePage from "../pages/PublicProfilePage.jsx";
import ExplorePage from "../pages/ExplorePage.jsx";
import ItemDetailPage from "../pages/ItemDetailPage.jsx";
import ErrorPage from "../pages/ErrorPage.jsx";
import FeedbackState from '../components/ui/FeedbackState.jsx';

// Estas páginas las visita poca gente o solo quien tiene sesión: cargarlas bajo demanda
// aligera el chunk inicial y la primera carga. Las públicas van en el chunk inicial porque son por donde se entra
// (enlaces compartidos y buscadores): perezosas, su código se pediría después del principal y retrasaría la llamada
// a la API y el LCP. La ficha, además, tiene que pintar su póster a tiempo para la transición desde la tarjeta.
const VotePage = lazy(() => import('../pages/VotePage.jsx'));
const WishlistPage = lazy(() => import('../pages/WishlistPage.jsx'));
const NewProposalPage = lazy(() => import('../pages/NewProposalPage.jsx'));
const ProfilePage = lazy(() => import('../pages/profile/ProfilePage.jsx'));
const VerifyEmailPage = lazy(() => import('../pages/auth/VerifyEmailPage.jsx'));
const MyListsPage = lazy(() => import('../pages/MyListsPage.jsx'));
const MyListEditPage = lazy(() => import('../pages/MyListEditPage.jsx'));
const OnboardingPage = lazy(() => import('../pages/OnboardingPage.jsx'));
const AuthPage = lazy(() => import('../pages/auth/AuthPage.jsx'));
const AdminLayout = lazy(() => import('../pages/admin/AdminLayout.jsx'));
const AdminUsers = lazy(() => import('../pages/admin/AdminUsers.jsx'));
const AdminCategories = lazy(() => import('../pages/admin/AdminCategories.jsx'));
const AdminItems = lazy(() => import('../pages/admin/AdminItems.jsx'));
const AdminProposals = lazy(() => import('../pages/admin/AdminProposals.jsx'));
const AdminLists = lazy(() => import('../pages/admin/AdminLists.jsx'));
const AdminReports = lazy(() => import('../pages/admin/AdminReports.jsx'));
const AdminListDetail = lazy(() => import('../pages/admin/AdminListDetail.jsx'));
const AdminUserDetail = lazy(() => import('../pages/admin/AdminUserDetail.jsx'));
const ForgotPasswordPage = lazy(() => import('../pages/auth/ForgotPasswordPage.jsx'));
const ResetPasswordPage = lazy(() => import('../pages/auth/ResetPasswordPage.jsx'));
const ForbiddenPage = lazy(() => import('../pages/auth/ForbiddenPage.jsx'));
const PrivacyPage = lazy(() => import('../pages/legal/PrivacyPage.jsx'));
const LegalNoticePage = lazy(() => import('../pages/legal/LegalNoticePage.jsx'));

const RouteFallback = () => <FeedbackState icon={Loader2} isLoading titleAs="p" title="Cargando…" customLayoutClass="min-h-loading"/>;

const AppRoutes = () => {
  return (
    <Suspense fallback={<RouteFallback/>}>
      <Routes>

        <Route path="/" element={<HomePage/>}/>

        <Route element={<RequireGuest/>}>
          <Route path="/login" element={<AuthPage/>}/>
          <Route path="/register" element={<AuthPage/>}/>
          <Route path="/forgot-password" element={<ForgotPasswordPage/>}/>
          <Route path="/password-reset/:token" element={<ResetPasswordPage/>}/>
        </Route>

        <Route path="/ranking" element={<RankingPage/>}/>
        <Route path="/buscar" element={<SearchPage/>}/>
        <Route path="/listas/:slug" element={<ListPage/>}/>
        <Route path="/u/:username" element={<PublicProfilePage/>}/>
        <Route path="/privacidad" element={<PrivacyPage/>}/>
        <Route path="/aviso-legal" element={<LegalNoticePage/>}/>
        <Route path="/:categorySlug" element={<CategoryPage/>}/>
        <Route path="/:categorySlug/explore" element={<ExplorePage/>}/>
        <Route path="/:categorySlug/item/:itemId" element={<ItemDetailPage/>}/>

        <Route path="/forbidden" element={<ForbiddenPage />}/>
        <Route path="/verify-email" element={<VerifyEmailPage/>}/>

        <Route element={<RequireAuth/>}>
          <Route element={<RequireVerified/>}>
            <Route path="/profile/:tab?" element={<ProfilePage/>}/>
            <Route path="/wishlist" element={<WishlistPage/>}/>
            <Route path="/mis-listas" element={<MyListsPage/>}/>
            <Route path="/mis-listas/:listId" element={<MyListEditPage/>}/>
            <Route path="/onboarding" element={<OnboardingPage/>}/>
            <Route path="/my-proposals" element={<Navigate to="/profile/proposals" replace/>}/>
            <Route path="/:categorySlug/proposals/new" element={<NewProposalPage/>}/>
            <Route path="/:categorySlug/proposals/:proposalId/edit" element={<NewProposalPage isEdit={true}/>}/>
            <Route path="/:categorySlug/vote" element={<VotePage/>}/>

            <Route element={<RequireAdmin/>}>
              <Route path="/admin" element={<AdminLayout/>}>
                <Route path="users" element={<AdminUsers/>}/>
                <Route path="users/:userId" element={<AdminUserDetail/>}/>
                <Route path="categories" element={<AdminCategories/>}/>
                <Route path="items" element={<AdminItems/>}/>
                <Route path="proposals" element={<AdminProposals/>}/>
                <Route path="lists" element={<AdminLists/>}/>
                <Route path="lists/:listId" element={<AdminListDetail/>}/>
                <Route path="reports" element={<AdminReports/>}/>
              </Route>
            </Route>
          </Route>
        </Route>

        <Route path="/404" element={<ErrorPage />}/>
        <Route path="*" element={<Navigate to="/404" replace />} />
      </Routes>
    </Suspense>
  );
};

export default AppRoutes;