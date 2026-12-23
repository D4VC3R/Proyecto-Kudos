import React from 'react';
import {Navigate} from 'react-router-dom';
import {User as UserIcon} from 'lucide-react';
// Componentes
import ProfileOverview from './ProfileOverview.jsx';
import MyProposalsPage from '../proposals/MyProposalsPage.jsx';
import MyVotesPage from '../votes/MyVotesPage.jsx';
import MyStatsPage from './MyStatsPage.jsx';
import MyDnaPage from './MyDnaPage.jsx';
import ComparisonLinkPage from '../comparison/ComparisonLinkPage.jsx';
import ProfilePrivacyPage from './ProfilePrivacyPage.jsx';
import ProfileInfoFormSkeleton from './ProfileInfoFormSkeleton.jsx';
import PageHeader from "../../components/ui/PageHeader.jsx";
import ProfileTabs from "./ProfileTabs.jsx";
import FeedbackState from '../../components/ui/FeedbackState.jsx';
// Hooks
import {useProfilePage} from './useProfilePage.js';

export const ProfilePage = () => {
  const {state, actions} = useProfilePage();
  const {activeTab, profile, isLoading, isError} = state;

  if (state.redirectTo) return <Navigate to={state.redirectTo} replace/>;

  return (
    <div className="flex w-full flex-col">
      <div className="mb-8 shrink-0">
        <PageHeader
          title="Mi"
          highlight="perfil"
          subtitle="Gestiona tu identidad, revisa tus contribuciones y analiza tus estadísticas."
        />
      </div>
      <ProfileTabs
        tabs={state.tabs}
        activeTab={state.activeTab}
        setActiveTab={actions.changeTab}
      />
      <div
        role="tabpanel"
        id={`profile-panel-${activeTab}`}
        aria-labelledby={`profile-tab-${activeTab}`}
        className="w-full min-h-loading"
      >
        {!isLoading && (isError || !profile) ? (
          <FeedbackState
            icon={UserIcon}
            titleAs="h2"
            title="Error al cargar perfil"
            description="No se pudo obtener la información de tu perfil. Intenta iniciar sesión de nuevo."
          />
        ) : (
          <>
            {activeTab === 'info' && (
              isLoading ? <ProfileInfoFormSkeleton/> : <ProfileOverview profile={profile}/>
            )}
            {activeTab === 'proposals' && (
              <MyProposalsPage/>
            )}
            {activeTab === 'votes' && (
              <MyVotesPage/>
            )}
            {activeTab === 'stats' && (
              <MyStatsPage/>
            )}
            {activeTab === 'dna' && (
              <MyDnaPage/>
            )}
            {activeTab === 'compare' && (
              <ComparisonLinkPage/>
            )}
            {activeTab === 'privacy' && (
              <ProfilePrivacyPage/>
            )}
          </>
        )}
      </div>
    </div>
  );
};

export default ProfilePage;