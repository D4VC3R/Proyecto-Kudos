import { LayoutGrid, Plus } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FilterBar from '../../../components/ui/FilterBar.jsx';
import Button from '../../../components/ui/Button.jsx';
import ConfirmModal from '../../../components/ui/ConfirmModal.jsx';
import AdminResults from '../AdminResults.jsx';
import AdminSearch from '../AdminSearch.jsx';
import AdminCategoriesTable from './AdminCategoriesTable.jsx';
import AdminCategoryFormBody from './AdminCategoryFormBody.jsx';
// Hooks
import { useAdminCategoriesPage } from './useAdminCategoriesPage.js';

const AdminCategoriesPage = () => {
  const { state, actions } = useAdminCategoriesPage();
  const { form, categoryToDelete } = state;

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Gestión de categorías">
        <Button onClick={actions.openCreate} icon={Plus}>Nueva</Button>
      </SectionHead>

      <FilterBar label="Filtrar categorías">
        <AdminSearch value={state.searchInput} onChange={actions.handleSearchChange} placeholder="Buscar categoría..."/>
      </FilterBar>

      <AdminResults
        query={state.query}
        rows={state.categories}
        icon={LayoutGrid}
        loadingText="Cargando categorías..."
        errorText="No se han podido cargar las categorías."
        emptyText="No se encontraron categorías."
      >
        {(categories) => (
          <AdminCategoriesTable categories={categories} onEdit={actions.openEdit} onDelete={actions.setCategoryToDelete}/>
        )}
      </AdminResults>

      <ConfirmModal
        isOpen={!!form}
        onClose={() => actions.setForm(null)}
        title={form?.slug ? 'Editar categoría' : 'Nueva categoría'}
        confirmText={form?.slug ? 'Guardar cambios' : 'Crear categoría'}
        mutation={state.saveCategory}
        variables={form}
        describeContent={false}
      >
        <AdminCategoryFormBody form={form} setForm={actions.setForm}/>
      </ConfirmModal>

      <ConfirmModal
        isOpen={!!categoryToDelete}
        onClose={() => actions.setCategoryToDelete(null)}
        title="Eliminar categoría"
        confirmText="Eliminar"
        isDanger
        mutation={state.deleteCategory}
        variables={categoryToDelete?.slug}
      >
        <p className="text-ink-muted">
          ¿Estás seguro de que deseas eliminar la categoría <span className="font-bold text-ink">{categoryToDelete?.name}</span>?
          <br/><br/>
          <span className="text-danger font-medium">Solo se puede eliminar si no tiene ítems, tampoco borrados. Sus propuestas se borrarán con ella de forma permanente.</span>
        </p>
      </ConfirmModal>
    </div>
  );
};

export default AdminCategoriesPage;
