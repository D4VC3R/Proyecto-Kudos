import { useId } from 'react';
import clsx from 'clsx';
import { FIELD_ERROR, FIELD_HINT, FIELD_LABEL, fieldControlClass } from './styles.js';

// Base común de Input, Textarea y Select: etiqueta, icono opcional, control (`as`) y mensaje de error. `hint` es la
// ayuda de debajo, que cede su sitio al error. `className` es del contenedor y `controlClassName` del control. Con
// `hideLabel` la etiqueta solo la leen los lectores de pantalla.
const Field = ({
  as: Control,
  id,
  label,
  hideLabel = false,
  labelEnd,
  icon: Icon,
  iconClassName = 'inset-y-0 items-center',
  registration,
  error,
  hint,
  className,
  controlClassName,
  ...props
}) => {
  const generatedId = useId();
  const fieldId = id ?? generatedId;
  const errorId = `${fieldId}-error`;
  const hintId = `${fieldId}-hint`;
  const showLabel = label && !hideLabel;

  return (
    <div className={className}>
      {label && hideLabel && <label htmlFor={fieldId} className="sr-only">{label}</label>}
      {(showLabel || labelEnd) && (
        <div className="mb-2 flex items-center justify-between">
          {showLabel ? <label htmlFor={fieldId} className={FIELD_LABEL}>{label}</label> : <span />}
          {labelEnd}
        </div>
      )}
      <div className="relative">
        {Icon && (
          <div className={clsx('pointer-events-none absolute left-0 flex pl-3 text-ink-muted', iconClassName)}>
            <Icon size={18} />
          </div>
        )}
        <Control
          id={fieldId}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? errorId : hint ? hintId : undefined}
          {...registration}
          {...props}
          className={fieldControlClass({ hasIcon: !!Icon, hasError: !!error, className: controlClassName })}
        />
      </div>
      {error && <span id={errorId} className={FIELD_ERROR}>{error.message || error}</span>}
      {!error && hint && <span id={hintId} className={FIELD_HINT}>{hint}</span>}
    </div>
  );
};

export default Field;
