import { ListPlus, Plus, ShieldAlert } from 'lucide-react';
// Componentes
import PageHeader from '../../components/ui/PageHeader.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import Button from '../../components/ui/Button.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import MyListCard from './MyListCard.jsx';
import MyListFormFields from './MyListFormFields.jsx';
// Hooks
import { useMyListsPage } from './useMyListsPage.js';

const MyListsPage = () => {
  const { state, actions } = useMyListsPage();

  return (
    <div className="flex w-full flex-col gap-6">
      <PageHeader title="Mis listas" subtitle="Agrupa títulos de cualquier categoría y decide quién puede verlos.">
        <div className="flex items-center gap-4">
          <p className="text-small text-ink-muted">
            <span className="font-semibold tabular-nums text-ink">{state.total}/{state.maxLists}</span> listas
          </p>
          <Button onClick={actions.handleOpenCreate} icon={Plus} disabled={!state.canCreate}>
            Nueva lista
          </Button>
        </div>
      </PageHeader>

      {state.isLoading ? (
        <FeedbackState icon={ListPlus} isLoading title="Cargando tus listas..." titleAs="h2" />
      ) : state.isError ? (
        <FeedbackState
          icon={ShieldAlert}
          title="Error"
          titleAs="h2"
          description="No se han podido cargar tus listas."
          iconColorClass="bg-danger/10 text-danger"
        />
      ) : state.lists.length === 0 ? (
        <FeedbackState
          icon={ListPlus}
          title="Todavía no tienes listas"
          titleAs="h2"
          description="Crea una o añade títulos desde cualquier ficha con «Añadir a lista»."
        />
      ) : (
        <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
          {state.lists.map((list) => (
            <li key={list.id} className="min-w-0">
              <MyListCard list={list} onDelete={actions.setListToDelete} />
            </li>
          ))}
        </ul>
      )}

      <ConfirmModal
        isOpen={Boolean(state.newList)}
        onClose={() => actions.setNewList(null)}
        title="Nueva lista"
        confirmText="Crear lista"
        mutation={state.createList}
        variables={state.newList}
        describeContent={false}
      >
        {state.newList && (
          <MyListFormFields
            idPrefix="create-list"
            formData={state.newList}
            setFormData={actions.setNewList}
            disabled={state.createList.isPending}
          />
        )}
      </ConfirmModal>

      <ConfirmModal
        isOpen={Boolean(state.listToDelete)}
        onClose={() => actions.setListToDelete(null)}
        title="Eliminar lista"
        confirmText="Eliminar"
        isDanger
        mutation={state.deleteList}
        variables={state.listToDelete?.id}
      >
        ¿Seguro que quieres eliminar la lista <span className="font-semibold">"{state.listToDelete?.title}"</span>?
        Dejará de verse y no se podrá recuperar.
      </ConfirmModal>
    </div>
  );
};

export default MyListsPage;
