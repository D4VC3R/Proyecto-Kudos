import { Users, Filter, Shield } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FilterBar from '../../../components/ui/FilterBar.jsx';
import Select from '../../../components/ui/Select.jsx';
import AdminResults from '../AdminResults.jsx';
import AdminSearch from '../AdminSearch.jsx';
import AdminUsersTable from './AdminUsersTable.jsx';
import AdminUserModals from './AdminUserModals.jsx';
// Hooks
import { useAdminUsersPage } from './useAdminUsersPage.js';
import { useAdminUserActions } from './useAdminUserActions.js';

const AdminUsersPage = () => {
  const { state, actions } = useAdminUsersPage();
  const userActions = useAdminUserActions();

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Gestión de usuarios"/>

      <FilterBar label="Filtrar usuarios">
        <Select
          label="Estado de la cuenta"
          icon={Filter}
          value={state.filters.is_banned}
          onChange={(e) => actions.handleFilterChange('is_banned', e.target.value)}
          placeholder="Todos"
          selectClassName="w-auto"
          options={[
            { value: '0', label: 'Activos' },
            { value: '1', label: 'Suspendidos' }
          ]}
        />
        <Select
          label="Rol"
          icon={Shield}
          value={state.filters.role}
          onChange={(e) => actions.handleFilterChange('role', e.target.value)}
          placeholder="Todos"
          selectClassName="w-auto"
          options={[
            { value: 'admin', label: 'Administradores' },
            { value: 'user', label: 'Usuarios' }
          ]}
        />
        <AdminSearch value={state.searchInput} onChange={actions.handleSearchChange} placeholder="Buscar..."/>
      </FilterBar>

      <AdminResults
        query={state.query}
        icon={Users}
        loadingText="Cargando usuarios..."
        errorText="No se pudieron cargar los usuarios. Verifica tus permisos."
        emptyText="No se encontraron usuarios con esos filtros."
        onPageChange={actions.setPage}
      >
        {(users) => <AdminUsersTable users={users} userActions={userActions}/>}
      </AdminResults>

      <AdminUserModals userActions={userActions}/>
    </div>
  );
};

export default AdminUsersPage;
