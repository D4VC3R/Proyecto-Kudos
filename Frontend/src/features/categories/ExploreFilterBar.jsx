import clsx from 'clsx';
import { ChevronDown } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import { usePopover } from '../../components/ui/popover/usePopover.js';
import ExploreFilterField from './ExploreFilterField.jsx';
import ExploreToggles from './ExploreToggles.jsx';
import FilterCount from './FilterCount.jsx';

const FilterMenu = ({ count, ...props }) => {
  const menu = usePopover({ placement: 'start' });

  return (
    <div ref={menu.containerRef} className="relative">
      <Button {...menu.triggerProps} variant="secondary" className={clsx('min-h-10 px-3', count > 0 && 'border-ink')}>
        {props.filter.label}
        <FilterCount count={count} />
        <ChevronDown aria-hidden="true" size={16} className="shrink-0" />
      </Button>
      {menu.isPanelMounted && (
        <div {...menu.panelProps} className="absolute left-0 top-full z-20 mt-2 w-72 rounded-md border border-line bg-surface p-4 shadow-raised">
          <ExploreFilterField {...props} />
        </div>
      )}
    </div>
  );
};

// Los filtros en escritorio: un desplegable por filtro y, con sesión, las casillas. Mientras llega la categoría, los
// desplegables reservan su fila para que la rejilla no baje.
const ExploreFilterBar = ({ fields, chips, values, isValuesError, isLoading, toggles, active, onChange }) => (
  <div role="search" aria-label="Filtros" className="flex flex-col gap-4 rounded-md border border-line bg-surface p-4">
    {isLoading ? <Skeleton className="h-10" /> : (
      <div className="flex flex-wrap gap-2">
        {fields.map((filter) => (
          <FilterMenu
            key={filter.key}
            filter={filter}
            count={chips.filter(({ key }) => key === filter.key).length}
            values={values[filter.key]}
            isValuesError={isValuesError}
            active={active}
            onChange={onChange}
          />
        ))}
      </div>
    )}
    {toggles && <ExploreToggles {...toggles} active={active} onChange={onChange} />}
  </div>
);

export default ExploreFilterBar;
