import { useState } from 'react';
import { ChevronDown, SlidersHorizontal } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Modal from '../../components/ui/Modal.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import ExploreFilterField from './ExploreFilterField.jsx';
import ExploreToggles from './ExploreToggles.jsx';
import FilterCount from './FilterCount.jsx';

// Los filtros por debajo de escritorio: el botón «Filtros» y el panel que abre. Se aplican al momento, como en la barra.
const ExploreFilterPanel = ({ fields, chips, values, isValuesError, isLoading, toggles, active, onChange, onClear }) => {
  const [isOpen, setIsOpen] = useState(false);

  const handleShowResults = () => {
    // En Safari pulsar un botón no lo enfoca: sin esto, un rango a medio escribir se cerraría sin aplicarse.
    document.activeElement?.blur();
    setIsOpen(false);
  };

  return (
    <>
      <Button variant="secondary" icon={SlidersHorizontal} onClick={() => setIsOpen(true)} aria-haspopup="dialog" className="min-h-10 px-3">
        Filtros
        <FilterCount count={chips.length} />
      </Button>
      <Modal
        isOpen={isOpen}
        onClose={() => setIsOpen(false)}
        title="Filtros"
        footer={(
          <>
            {/* `aria-disabled` y no `disabled`: al limpiar perdería el foco. */}
            <Button variant="link" className="mr-auto min-h-11 text-small" aria-disabled={chips.length === 0} onClick={onClear}>Limpiar todo</Button>
            <Button onClick={handleShowResults}>Ver resultados</Button>
          </>
        )}
      >
        {toggles && <div className="mb-4"><ExploreToggles {...toggles} active={active} onChange={onChange} /></div>}
        {isLoading ? <Skeleton className="h-60" /> : fields.map((filter) => (
          <details key={filter.key} className="group border-t border-line">
            <summary className={`flex min-h-11 cursor-pointer list-none items-center justify-between rounded-sm font-semibold text-ink ${FOCUS_RING}`}>
              <span className="flex items-center gap-2">
                {filter.label}
                <FilterCount count={chips.filter(({ key }) => key === filter.key).length} />
              </span>
              <ChevronDown aria-hidden="true" size={18} className="shrink-0 group-open:rotate-180" />
            </summary>
            <div className="pb-4 pt-1">
              <ExploreFilterField filter={filter} values={values[filter.key]} isValuesError={isValuesError} active={active} onChange={onChange} />
            </div>
          </details>
        ))}
      </Modal>
    </>
  );
};

export default ExploreFilterPanel;
