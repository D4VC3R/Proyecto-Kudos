import Tabs from '../../components/ui/Tabs.jsx';

const ProfileTabs = ({ tabs, activeTab, setActiveTab }) => (
  <Tabs
    items={tabs}
    activeId={activeTab}
    onChange={setActiveTab}
    label="Secciones del perfil"
    idPrefix="profile"
    className="mb-6"
  />
);

export default ProfileTabs;
