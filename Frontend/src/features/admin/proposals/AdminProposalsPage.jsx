import { FileText } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FilterBar from '../../../components/ui/FilterBar.jsx';
import Select from '../../../components/ui/Select.jsx';
import ConfirmModal from '../../../components/ui/ConfirmModal.jsx';
import AdminCategoryFilter from '../AdminCategoryFilter.jsx';
import AdminResults from '../AdminResults.jsx';
import AdminSearch from '../AdminSearch.jsx';
import AdminProposalsTable from './AdminProposalsTable.jsx';
import AdminProposalReviewBody from './AdminProposalReviewBody.jsx';
// Hooks
import { useAdminProposalsPage } from './useAdminProposalsPage.js';

const AdminProposalsPage = () => {
  const { state, actions } = useAdminProposalsPage();
  const { filters, review } = state;
  const isAccepting = review?.status === 'accepted';

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Revisión de propuestas"/>

      <FilterBar label="Filtrar propuestas">
        <AdminCategoryFilter
          value={filters.category_id}
          onChange={(e) => actions.handleFilterChange('category_id', e.target.value)}
        />
        <Select
          label="Estado"
          value={filters.status}
          onChange={(e) => actions.handleFilterChange('status', e.target.value)}
          placeholder="Todas"
          selectClassName="w-auto"
          options={[
            { value: 'pending', label: 'Pendientes' },
            { value: 'accepted', label: 'Aceptadas' },
            { value: 'rejected', label: 'Rechazadas' },
            { value: 'changes_requested', label: 'Cambios' }
          ]}
        />
        <AdminSearch value={state.searchInput} onChange={actions.handleSearchChange} placeholder="Buscar propuesta..."/>
      </FilterBar>

      <AdminResults
        query={state.query}
        icon={FileText}
        loadingText="Cargando propuestas..."
        errorText="No se han podido cargar las propuestas."
        emptyText="No hay propuestas con estos filtros."
        onPageChange={actions.setPage}
      >
        {(proposals) => <AdminProposalsTable proposals={proposals} onReview={actions.openReview}/>}
      </AdminResults>

      <ConfirmModal
        isOpen={!!review}
        onClose={() => actions.setReview(null)}
        title={isAccepting ? 'Aprobar propuesta' : 'Rechazar propuesta'}
        confirmText={isAccepting ? 'Aprobar' : 'Rechazar'}
        isDanger={!isAccepting}
        mutation={state.reviewProposal}
        variables={review}
        describeContent={false}
      >
        <AdminProposalReviewBody review={review} setReview={actions.setReview}/>
      </ConfirmModal>
    </div>
  );
};

export default AdminProposalsPage;
