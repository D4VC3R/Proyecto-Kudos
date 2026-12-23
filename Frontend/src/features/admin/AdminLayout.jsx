import { Outlet } from 'react-router-dom';
import PageHeader from '../../components/ui/PageHeader.jsx';
import AdminNav from './AdminNav.jsx';

const AdminLayout = () => {
  return (
    <div className="flex w-full flex-col gap-6 animate-fade-in">
      <PageHeader title="Administración" subtitle="Centro de gestión y moderación de la aplicación"/>
      <AdminNav/>
      <Outlet/>
    </div>
  );
};

export default AdminLayout;
