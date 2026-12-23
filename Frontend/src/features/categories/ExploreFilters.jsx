import React from 'react';
import { X } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FilterBar from '../../components/ui/FilterBar.jsx';
import Select from '../../components/ui/Select.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';

// En móvil, los dos filtros de cada categoría caben en una fila; el ancho fijo evita que cambien al llegar sus valores.
const FIELD = 'min-w-0 flex-1 basis-32 sm:w-52 sm:flex-none';

// Filtros por atributos de Explorar: un selector por atributo filtrable y el botón que los quita todos. Mientras carga
// la categoría, reserva el mismo alto para que la rejilla no baje. Sin atributos filtrables no pinta nada.
const ExploreFilters = ({ ref, filters, isLoading, hasActiveFilters, onChange, onClear }) => {
  if (isLoading) {
    return (
      <div aria-hidden="true" className="flex flex-wrap items-end gap-3 rounded-md border border-line bg-surface p-3">
        {Array.from({ length: 2 }, (_, i) => (
          <div key={i} className={FIELD}>
            <p className="mb-2 text-small">&nbsp;</p>
            <Skeleton className="h-10" />
          </div>
        ))}
        {hasActiveFilters && <div className="h-11 w-full sm:hidden" />}
      </div>
    );
  }

  if (filters.length === 0) return null;

  return (
    <div ref={ref}>
      <FilterBar label="Filtros">
        {filters.map((filter) => (
          <Select
            key={filter.key}
            label={filter.label}
            placeholder="Cualquiera"
            options={filter.options}
            value={filter.value}
            onChange={(event) => onChange(filter.key, event.target.value)}
            disabled={filter.isDisabled}
            className={FIELD}
            selectClassName="pr-2"
          />
        ))}
        {hasActiveFilters && (
          <Button variant="ghost" icon={X} onClick={onClear} className="w-full sm:w-auto">Quitar filtros</Button>
        )}
      </FilterBar>
    </div>
  );
};

export default ExploreFilters;
