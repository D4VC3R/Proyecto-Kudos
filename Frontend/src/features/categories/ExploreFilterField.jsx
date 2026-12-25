import { useEffect, useRef, useState } from 'react';
import Checkbox from '../../components/ui/Checkbox.jsx';
import Input from '../../components/ui/Input.jsx';
import Radio from '../../components/ui/Radio.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import { formatCount } from '../../lib/formatters.js';
import { getFilterOptions } from './exploreFilters.js';

const CHOICE = 'py-1.5';

const OptionsField = ({ filter: { key }, active, values, isValuesError, onChange }) => {
  if (!values) {
    return isValuesError
      ? <p className="text-small text-ink-muted">No se han podido cargar las opciones. Inténtalo más tarde.</p>
      : <Skeleton className="h-24" />;
  }

  const selected = active[key] ?? [];
  const options = getFilterOptions(values, selected);
  if (options.length === 0) return <p className="text-small text-ink-muted">Todavía no hay opciones.</p>;

  return (
    // El relleno deja sitio al anillo de foco, que el desplazamiento recortaría.
    <div className="-mx-1 max-h-60 overflow-y-auto px-1">
      {options.map(({ value, count }) => (
        <Checkbox
          key={value}
          label={count === undefined ? value : `${value} (${formatCount(count)})`}
          checked={selected.includes(value)}
          onChange={(event) => onChange({
            [key]: event.target.checked ? [...selected, value] : selected.filter((other) => other !== value),
          })}
          className={CHOICE}
        />
      ))}
    </div>
  );
};

// Se aplica al salir del grupo o con Intro, y no con cada tecla: a medio escribir, «19» no es un año.
const RangeField = ({ filter: { params, min, max, unit }, active, onChange }) => {
  const [draft, setDraft] = useState({});
  const [hasErrors, setHasErrors] = useState(false);
  const groupRef = useRef(null);
  const isPressingRef = useRef(false);

  const values = params.map((param) => draft[param] ?? String(active[param] ?? ''));
  const isInvalid = (value) => value !== '' && !(Number.isInteger(Number(value)) && value >= min && value <= max);

  const apply = () => {
    if (Object.keys(draft).length === 0) return;
    const isAnyInvalid = values.some(isInvalid);
    setHasErrors(isAnyInvalid);
    if (isAnyInvalid) return;
    onChange(Object.fromEntries(params.map((param, index) => [param, values[index] === '' ? undefined : Number(values[index])])));
    setDraft({});
  };

  // Al pulsar fuera, el foco sale antes de soltar. Aplicarlo entonces añadiría la ficha del rango y movería lo que se
  // está pulsando, que se quedaría sin su clic: se espera a soltar. No al clic, que ya habría cambiado la casilla pulsada.
  useEffect(() => {
    const handlePointerDown = () => {
      isPressingRef.current = true;
    };
    // Un toque para desplazarse acaba sin `mouseup`. Se espera un instante porque el desplegable se cierra, y saca el
    // foco, justo después de este evento.
    const handlePointerEnd = () => {
      setTimeout(() => {
        isPressingRef.current = false;
      });
    };
    // Por dónde se suelta y no por el foco: en iOS, tocar un botón puede dejarlo en el campo.
    const handleMouseUp = (event) => {
      if (!groupRef.current.contains(event.target)) apply();
    };

    document.addEventListener('pointerdown', handlePointerDown);
    document.addEventListener('pointerup', handlePointerEnd);
    document.addEventListener('pointercancel', handlePointerEnd);
    document.addEventListener('mouseup', handleMouseUp);
    return () => {
      document.removeEventListener('pointerdown', handlePointerDown);
      document.removeEventListener('pointerup', handlePointerEnd);
      document.removeEventListener('pointercancel', handlePointerEnd);
      document.removeEventListener('mouseup', handleMouseUp);
    };
  });

  return (
    <div
      ref={groupRef}
      className="flex gap-3"
      onBlur={(event) => !isPressingRef.current && !event.currentTarget.contains(event.relatedTarget) && apply()}
      onKeyDown={(event) => event.key === 'Enter' && apply()}
    >
      {['Desde', 'Hasta'].map((label, index) => (
        <Input
          key={label}
          type="number"
          inputMode="numeric"
          min={min}
          max={max}
          label={label}
          hint={unit}
          error={hasErrors && isInvalid(values[index]) && `Entre ${min} y ${max}`}
          value={values[index]}
          onChange={(event) => setDraft({ ...draft, [params[index]]: event.target.value })}
          className="min-w-0 flex-1"
        />
      ))}
    </div>
  );
};

const ScoreField = ({ filter: { key, steps }, active, onChange }) => {
  // Un enlace puede traer una nota que no es ninguno de los pasos.
  const options = [...new Set([...steps, active[key] ?? steps[0]])].sort((a, b) => b - a);

  return [undefined, ...options].map((score) => (
    <Radio
      key={score ?? 'any'}
      name={key}
      label={score === undefined ? 'Cualquiera' : `${score} o más`}
      checked={active[key] === score}
      onChange={() => onChange({ [key]: score })}
      className={CHOICE}
    />
  ));
};

const FIELDS = { options: OptionsField, range: RangeField, score: ScoreField };

// El campo de un filtro, según su tipo. El nombre visible lo pone quien lo abre.
const ExploreFilterField = (props) => {
  const FilterField = FIELDS[props.filter.type];

  return (
    <fieldset className="min-w-0">
      <legend className="sr-only">{props.filter.label}</legend>
      <FilterField {...props} />
    </fieldset>
  );
};

export default ExploreFilterField;
