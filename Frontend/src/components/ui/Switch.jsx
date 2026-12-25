import { useId } from 'react';
import clsx from 'clsx';
import { FOCUS_RING } from './styles.js';

/**
 * Interruptor: lo que se guarda al cambiarlo. Lo que espera a un botón de guardar es un `Checkbox`.
 *
 * Es una casilla nativa con `role="switch"`: el atributo `switch` de HTML solo lo tiene Safari. Las demás props son del
 * control.
 *
 * @param {object} props
 * @param {string} props.label
 * @param {string} props.description Qué hace; se anuncia después del nombre.
 */
const Switch = ({ label, description, ...props }) => {
  const id = useId();

  return (
    <div className="flex items-start justify-between gap-4">
      <div className="flex min-w-0 flex-col gap-1">
        <label htmlFor={id} className="cursor-pointer font-semibold text-ink">{label}</label>
        <p id={`${id}-description`} className="text-small text-ink-muted">{description}</p>
      </div>
      <span className="relative inline-flex h-6 w-11 shrink-0">
        <input
          {...props}
          id={id}
          type="checkbox"
          role="switch"
          aria-describedby={`${id}-description`}
          className={clsx(
            'peer h-full w-full cursor-pointer appearance-none rounded-full border border-line-strong bg-surface checked:border-accent checked:bg-accent motion-safe:transition-colors',
            FOCUS_RING,
          )}
        />
        {/* El borde transparente es lo que se ve con los colores forzados del sistema, que quitan los fondos. */}
        <span
          aria-hidden="true"
          className="pointer-events-none absolute left-1 top-1 h-4 w-4 rounded-full border border-transparent bg-ink-muted peer-checked:translate-x-5 peer-checked:bg-on-accent motion-safe:transition-transform"
        />
      </span>
    </div>
  );
};

export default Switch;
