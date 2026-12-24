import { Flag } from 'lucide-react';
// Componentes
import SectionHead from '../../../components/ui/SectionHead.jsx';
import FilterBar from '../../../components/ui/FilterBar.jsx';
import Select from '../../../components/ui/Select.jsx';
import ConfirmModal from '../../../components/ui/ConfirmModal.jsx';
import AdminResults from '../AdminResults.jsx';
import AdminReportsTable from './AdminReportsTable.jsx';
import AdminReportResolveBody from './AdminReportResolveBody.jsx';
// Hooks y utilidades
import { useAdminReportsPage } from './useAdminReportsPage.js';
import { REPORT_STATUS_OPTIONS, REPORTABLE_TYPE_OPTIONS } from '../../moderation/reports.js';

const ACTIONS = {
  hide: { verb: 'Ocultar', title: 'Ocultar contenido' },
  delete: { verb: 'Eliminar', title: 'Eliminar contenido' },
  dismiss: { verb: 'Descartar', title: 'Descartar reporte' },
};

const AdminReportsPage = () => {
  const { state, actions } = useAdminReportsPage();
  const { filters, resolution } = state;
  const { verb, title } = ACTIONS[resolution?.action] ?? {};
  const isDelete = resolution?.action === 'delete';

  return (
    <div className="flex flex-col gap-6 animate-fade-in relative">
      <SectionHead title="Cola de reportes"/>

      <FilterBar label="Filtrar reportes">
        <Select
          label="Estado"
          value={filters.status}
          onChange={(e) => actions.handleFilterChange('status', e.target.value)}
          placeholder="Todos"
          selectClassName="w-auto"
          options={REPORT_STATUS_OPTIONS}
        />
        <Select
          label="Tipo de contenido"
          icon={Flag}
          value={filters.reportable_type}
          onChange={(e) => actions.handleFilterChange('reportable_type', e.target.value)}
          placeholder="Todo el contenido"
          selectClassName="w-auto"
          options={REPORTABLE_TYPE_OPTIONS}
        />
      </FilterBar>

      <AdminResults
        query={state.query}
        icon={Flag}
        loadingText="Cargando reportes..."
        errorText="No se han podido cargar los reportes."
        emptyText="No hay reportes con estos filtros."
        onPageChange={actions.setPage}
      >
        {(reports) => <AdminReportsTable reports={reports} onResolve={actions.openResolution}/>}
      </AdminResults>

      <ConfirmModal
        isOpen={!!resolution}
        onClose={() => actions.setResolution(null)}
        title={title}
        confirmText={isDelete && resolution.report.reportable_type === 'user' ? 'Vaciar perfil' : verb}
        isDanger={isDelete}
        mutation={state.resolveReport}
        variables={resolution}
        describeContent={false}
      >
        <AdminReportResolveBody verb={verb} resolution={resolution} setResolution={actions.setResolution}/>
      </ConfirmModal>
    </div>
  );
};

export default AdminReportsPage;
