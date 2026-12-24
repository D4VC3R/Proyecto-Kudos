import { Link } from 'react-router-dom';
import { X } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
import FilterBar from '../../components/ui/FilterBar.jsx';
import Select from '../../components/ui/Select.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import { SourceLink } from '../items/ItemAttribution.jsx';
import { getProfileTabPath } from '../profile/profileTabs.js';

// En móvil, los dos filtros de cada categoría caben en una fila; el ancho fijo evita que cambien al llegar sus valores.
const FIELD = 'min-w-0 flex-1 basis-32 sm:w-52 sm:flex-none';
const PLATFORMS = 'flex min-h-11 w-full flex-wrap items-center gap-x-3 sm:w-auto';

// Filtros por atributos de Explorar: un selector por atributo filtrable y el botón que los quita todos. Mientras carga
// la categoría, reserva el mismo alto para que la rejilla no baje. Sin atributos filtrables no pinta nada.
// `platforms` es el filtro «En mis plataformas», o `null` donde no lo hay.
const ExploreFilters = ({ ref, filters, platforms, isLoading, hasActiveFilters, onChange, onPlatformsChange, onClear }) => {
  if (isLoading) {
    return (
      <div aria-hidden="true" className="flex flex-wrap items-end gap-3 rounded-md border border-line bg-surface p-3">
        {Array.from({ length: 2 }, (_, i) => (
          <div key={i} className={FIELD}>
            <p className="mb-2 text-small">&nbsp;</p>
            <Skeleton className="h-10" />
          </div>
        ))}
        {platforms && <div className={PLATFORMS} />}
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
        {platforms && (
          <div className={PLATFORMS}>
            {platforms.isLoading || platforms.hasChosen ? (
              <Checkbox
                label="En mis plataformas"
                checked={platforms.isActive}
                onChange={(event) => onPlatformsChange(event.target.checked)}
                disabled={platforms.isLoading}
              />
            ) : (
              <Button as={Link} to={getProfileTabPath('platforms')} variant="link">Elige tus plataformas</Button>
            )}
            <p className="text-caption text-ink-muted">
              Datos de <SourceLink href="https://www.justwatch.com/es">JustWatch</SourceLink>
            </p>
          </div>
        )}
        {hasActiveFilters && (
          <Button variant="ghost" icon={X} onClick={onClear} className="w-full sm:w-auto">Quitar filtros</Button>
        )}
      </FilterBar>
    </div>
  );
};

export default ExploreFilters;
