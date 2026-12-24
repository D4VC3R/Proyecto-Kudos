import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, UserSquare, ShieldAlert } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FeedbackState from '../../../components/ui/FeedbackState.jsx';
import Button from '../../../components/ui/Button.jsx';
import AdminUserModals from './AdminUserModals.jsx';
import AdminUserIdCard from './AdminUserIdCard';
import AdminUserStatsPanel from './AdminUserStatsPanel';
import AdminUserAdvancedDetails from './AdminUserAdvancedDetails';
// Hooks
import { useAdminUserDetail } from '../useAdminQueries.js';
import { useAdminUserActions } from './useAdminUserActions.js';

const AdminUserDetailPage = () => {
  const { userId } = useParams();
  const { data: user, isLoading, isError } = useAdminUserDetail(userId);
  const userActions = useAdminUserActions();

  if (isLoading) return <FeedbackState icon={UserSquare} isLoading titleAs="h2" title="Cargando perfil de usuario..."/>;
  if (isError || !user) return <FeedbackState icon={ShieldAlert} titleAs="h2" title="Error" description="No se ha podido cargar la información del usuario." iconColorClass="bg-danger/10 text-danger"/>;

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Detalles del usuario">
        <Button as={Link} to="/admin/users" variant="ghost" icon={ArrowLeft}>
          Volver a usuarios
        </Button>
      </SectionHead>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <AdminUserIdCard user={user} userActions={userActions}/>
        <div className="lg:col-span-2 flex flex-col gap-6">
          <AdminUserStatsPanel user={user}/>
          <AdminUserAdvancedDetails user={user}/>
        </div>
      </div>

      <AdminUserModals userActions={userActions}/>
    </div>
  );
};

export default AdminUserDetailPage;
