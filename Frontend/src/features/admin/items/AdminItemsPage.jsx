import { Target } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FilterBar from '../../../components/ui/FilterBar.jsx';
import Select from '../../../components/ui/Select.jsx';
import ConfirmModal from '../../../components/ui/ConfirmModal.jsx';
import AdminCategoryFilter from '../AdminCategoryFilter.jsx';
import AdminResults from '../AdminResults.jsx';
import AdminSearch from '../AdminSearch.jsx';
import AdminItemsTable from './AdminItemsTable.jsx';
import AdminItemModerateBody from './AdminItemModerateBody.jsx';
// Hooks
import { useAdminItemsPage } from './useAdminItemsPage.js';

const AdminItemsPage = () => {
  const { state, actions } = useAdminItemsPage();
  const { filters, moderation, itemToDelete } = state;

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Gestión de ítems"/>

      <FilterBar label="Filtrar ítems">
        <AdminCategoryFilter
          value={filters.category_id}
          onChange={(e) => actions.handleFilterChange('category_id', e.target.value)}
        />
        <Select
          label="Estado"
          value={filters.status}
          onChange={(e) => actions.handleFilterChange('status', e.target.value)}
          placeholder="Todos"
          selectClassName="w-auto"
          options={[
            { value: 'active', label: 'Activos' },
            { value: 'inactive', label: 'Inactivos' }
          ]}
        />
        <AdminSearch value={state.searchInput} onChange={actions.handleSearchChange} placeholder="Buscar ítem..."/>
      </FilterBar>

      <AdminResults
        query={state.query}
        icon={Target}
        loadingText="Cargando ítems..."
        errorText="No se han podido cargar los ítems."
        emptyText="No se encontraron ítems con estos filtros."
        onPageChange={actions.setPage}
      >
        {(items) => <AdminItemsTable items={items} onModerate={actions.openModeration} onDelete={actions.setItemToDelete}/>}
      </AdminResults>

      <ConfirmModal
        isOpen={!!moderation}
        onClose={() => actions.setModeration(null)}
        title="Moderar ítem"
        confirmText="Moderar"
        mutation={state.moderateItem}
        variables={moderation}
        describeContent={false}
      >
        <AdminItemModerateBody moderation={moderation} setModeration={actions.setModeration}/>
      </ConfirmModal>

      <ConfirmModal
        isOpen={!!itemToDelete}
        onClose={() => actions.setItemToDelete(null)}
        title="Eliminar ítem"
        confirmText="Eliminar"
        isDanger
        mutation={state.deleteItem}
        variables={itemToDelete?.id}
      >
        <p className="text-ink-muted">
          ¿Estás seguro de eliminar el ítem <span className="font-bold text-ink">{itemToDelete?.name}</span>?
          Se perderán todos los votos y comentarios.
        </p>
      </ConfirmModal>
    </div>
  );
};

export default AdminItemsPage;
