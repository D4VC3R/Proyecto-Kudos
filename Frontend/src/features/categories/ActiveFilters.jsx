import { X } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Chip from '../../components/ui/Chip.jsx';

// Las fichas de los filtros activos, que se quitan de una en una o todas a la vez.
const ActiveFilters = ({ chips, onRemove, onClear, onEmpty }) => {
  const handleRemove = (event, changes) => {
    // La ficha pulsada desaparece: el foco pasa a la siguiente (la última es «Limpiar todo»).
    if (chips.length > 1) event.currentTarget.closest('li').nextElementSibling.querySelector('button').focus();
    else onEmpty();
    onRemove(changes);
  };

  return (
    <ul aria-label="Filtros activos" className="flex flex-wrap items-center gap-2">
      {chips.map(({ id, group, label, changes }) => (
        <li key={id} className="min-w-0">
          <Chip as="button" type="button" onClick={(event) => handleRemove(event, changes)} className="min-h-8 max-w-full gap-1.5 bg-surface px-3">
            <span className="sr-only">Quitar {group && `${group}: `}</span>
            <span className="truncate">{label}</span>
            <X aria-hidden="true" size={14} className="shrink-0" />
          </Chip>
        </li>
      ))}
      <li>
        <Button variant="link" onClick={onClear} className="min-h-8 px-1 text-small">Limpiar todo</Button>
      </li>
    </ul>
  );
};

export default ActiveFilters;
