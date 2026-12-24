import { ListOrdered, Plus } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FilterBar from '../../../components/ui/FilterBar.jsx';
import Button from '../../../components/ui/Button.jsx';
import ConfirmModal from '../../../components/ui/ConfirmModal.jsx';
import AdminResults from '../AdminResults.jsx';
import AdminSearch from '../AdminSearch.jsx';
import AdminListsTable from './AdminListsTable.jsx';
import AdminListFormBody from './AdminListFormBody.jsx';
// Hooks
import { useAdminListsPage } from './useAdminListsPage.js';

const AdminListsPage = () => {
  const { state, actions } = useAdminListsPage();
  const { form, listToDelete } = state;

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Listas editoriales">
        <Button onClick={actions.openCreate} icon={Plus}>Nueva</Button>
      </SectionHead>

      <FilterBar label="Filtrar listas">
        <AdminSearch value={state.searchInput} onChange={actions.handleSearchChange} placeholder="Buscar lista..."/>
      </FilterBar>

      <AdminResults
        query={state.query}
        rows={state.lists}
        icon={ListOrdered}
        loadingText="Cargando listas..."
        errorText="No se han podido cargar las listas."
        emptyText="No hay listas editoriales."
      >
        {(lists) => <AdminListsTable lists={lists} onEdit={actions.openEdit} onDelete={actions.setListToDelete}/>}
      </AdminResults>

      <ConfirmModal
        isOpen={!!form}
        onClose={() => actions.setForm(null)}
        title={form?.id ? 'Editar lista' : 'Nueva lista'}
        confirmText={form?.id ? 'Guardar cambios' : 'Crear lista'}
        mutation={state.saveList}
        variables={form}
        describeContent={false}
      >
        <AdminListFormBody form={form} setForm={actions.setForm}/>
      </ConfirmModal>

      <ConfirmModal
        isOpen={!!listToDelete}
        onClose={() => actions.setListToDelete(null)}
        title="Eliminar lista"
        confirmText="Eliminar"
        isDanger
        mutation={state.deleteList}
        variables={listToDelete?.id}
      >
        <p className="text-ink-muted">
          ¿Seguro que quieres eliminar la lista <span className="font-bold text-ink">"{listToDelete?.title}"</span>?
          Dejará de verse en la portada.
        </p>
      </ConfirmModal>
    </div>
  );
};

export default AdminListsPage;
