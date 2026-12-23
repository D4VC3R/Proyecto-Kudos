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
import Tabs from '../../components/ui/Tabs.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
// Hooks
import {useProfilePage} from './useProfilePage.js';
import {profileTabs} from './profileTabs.js';

// «Información» no está: usa el perfil que pide la página.
const PANELS = {
  proposals: MyProposalsPage,
  votes: MyVotesPage,
  stats: MyStatsPage,
  dna: MyDnaPage,
  compare: ComparisonLinkPage,
  privacy: ProfilePrivacyPage,
};

const ProfilePage = () => {
  const {state, actions} = useProfilePage();
  const {activeTab, profile, isLoading, isError} = state;
  const Panel = PANELS[activeTab];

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
      <Tabs
        items={profileTabs}
        activeId={activeTab}
        onChange={actions.changeTab}
        label="Secciones del perfil"
        idPrefix="profile"
        className="mb-6"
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
        ) : Panel ? <Panel/> : isLoading ? <ProfileInfoFormSkeleton/> : <ProfileOverview profile={profile}/>}
      </div>
    </div>
  );
};

export default ProfilePage;
