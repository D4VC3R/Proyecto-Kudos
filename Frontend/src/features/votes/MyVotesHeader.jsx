import { Link } from 'react-router-dom';
import { Filter } from 'lucide-react';
import SectionHead from '../../components/ui/SectionHead.jsx';
import Button from '../../components/ui/Button.jsx';
import SelectFilter from '../../components/ui/SelectFilter.jsx';
import { useCategories } from '../categories/useCategoryQueries.js';

const VIEWS = [
  { type: undefined, label: 'Todos' },
  { type: 'vote', label: 'Votados' },
  { type: 'not_interested', label: 'No me interesan' },
];

const MyVotesHeader = ({ total, filters, onFilterChange }) => {
  const { data: categories = [] } = useCategories();

  return (
    <div className="flex flex-col gap-4">
      <SectionHead title="Historial de votaciones">
        <Button as={Link} to="/importar" variant="link">Importar notas</Button>
      </SectionHead>
      <p className="text-small text-ink-muted">Echa un vistazo a tu historial de votaciones.</p>

      <div className="flex flex-wrap items-center gap-3">
        <div role="group" aria-label="Tipo de voto" className="flex flex-wrap gap-2">
          {VIEWS.map(({ type, label }) => (
            <Button
              key={label}
              variant="secondary"
              aria-pressed={filters.type === type}
              onClick={() => onFilterChange({ type })}
            >
              {label}
            </Button>
          ))}
        </div>

        <SelectFilter
          label="Categoría"
          icon={Filter}
          value={filters.category_slug ?? ''}
          onChange={(event) => onFilterChange({ category_slug: event.target.value || undefined })}
          options={categories.map(({ slug, name }) => ({ value: slug, label: name }))}
          defaultOption="Todas las categorías"
        />

        <p data-votes-total className="text-small text-ink-muted">{total} en total</p>
      </div>
    </div>
  );
};

export default MyVotesHeader;
