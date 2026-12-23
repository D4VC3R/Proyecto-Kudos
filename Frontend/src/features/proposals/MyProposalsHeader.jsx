import { Filter, Search } from 'lucide-react';
// Componentes
import SectionHead from "../../components/ui/SectionHead.jsx";
import Input from "../../components/ui/Input.jsx";
import SelectFilter from "../../components/ui/SelectFilter.jsx";
import { PROPOSAL_STATUS } from './proposalStatus.js';

const STATUS_OPTIONS = Object.entries(PROPOSAL_STATUS).map(([value, { label }]) => ({ value, label }));

const MyProposalsHeader = ({ meta, filters, updateParams }) => {
  return (
    <div className="flex flex-col gap-4">
      <SectionHead title="Mis propuestas" />
      <p className="text-small text-ink-muted">{meta.total || 0} propuestas enviadas en total</p>

      <div className="flex flex-wrap items-center gap-3">
        <SelectFilter
          label="Estado"
          icon={Filter}
          value={filters.status || ''}
          onChange={(e) => updateParams({ status: e.target.value })}
          options={STATUS_OPTIONS}
          defaultOption="Todos los estados"
        />

        <Input
          hideLabel
          label="Buscar propuesta"
          type="search"
          icon={Search}
          placeholder="Buscar propuesta..."
          value={filters.search || ''}
          onChange={(e) => updateParams({ search: e.target.value })}
          className="w-full sm:w-64"
        />
      </div>
    </div>
  );
};

export default MyProposalsHeader;
