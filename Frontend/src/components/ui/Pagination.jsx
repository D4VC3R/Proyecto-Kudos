import React, { useId, useState } from 'react';
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react';
import Button from './Button.jsx';
import { FIELD_ERROR, fieldControlClass } from './fieldStyles.js';

// Los botones de los extremos y el salto a una página hacen falta porque hay listados con muchas páginas.
const Pagination = ({ meta, onPageChange }) => {
  const inputId = useId();
  const [pageInput, setPageInput] = useState('');
  const [jumpError, setJumpError] = useState('');

  if (!meta || meta.last_page <= 1) return null;

  const { current_page, last_page, total } = meta;

  // Comprobaciones de límite del paginado.
  const goTo = (page) => {
    if (page >= 1 && page <= last_page && page !== current_page) {
      onPageChange(page);
    }
  };

  const handleJump = (e) => {
    e.preventDefault();
    const value = pageInput.trim();
    const page = Number(value);

    if (!/^\d+$/.test(value) || page < 1 || page > last_page) {
      setJumpError(`Escribe un número de página entre 1 y ${last_page}.`);
      return;
    }

    setPageInput('');
    setJumpError('');
    goTo(page);
  };

  return (
    <nav aria-label="Paginación" data-pagination className="mt-6 flex flex-col gap-3 border-t border-line pt-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="hidden text-small text-ink-muted sm:block">
          Mostrando un total de <span className="font-semibold text-ink">{total}</span> resultados
        </p>
        {/* Texto vivo: hace de equivalente a aria-current, porque no hay números de página enlazados. */}
        <p aria-live="polite" className="text-small font-semibold tabular-nums text-ink">Página {current_page} de {last_page}</p>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <div className="flex items-center gap-2">
          <Button variant="ghost" data-page-action="first" className="px-3 sm:px-4" onClick={() => goTo(1)} disabled={current_page <= 1}>
            <ChevronsLeft aria-hidden="true" size={18} className="shrink-0" />
            <span className="sr-only sm:not-sr-only">Primera</span>
          </Button>
          <Button variant="ghost" data-page-action="previous" className="px-3 sm:px-4" onClick={() => goTo(current_page - 1)} disabled={current_page <= 1}>
            <ChevronLeft aria-hidden="true" size={18} className="shrink-0" />
            <span className="sr-only sm:not-sr-only">Anterior</span>
          </Button>
          <Button variant="ghost" data-page-action="next" className="px-3 sm:px-4" onClick={() => goTo(current_page + 1)} disabled={current_page >= last_page}>
            <span className="sr-only sm:not-sr-only">Siguiente</span>
            <ChevronRight aria-hidden="true" size={18} className="shrink-0" />
          </Button>
          <Button variant="ghost" data-page-action="last" className="px-3 sm:px-4" onClick={() => goTo(last_page)} disabled={current_page >= last_page}>
            <span className="sr-only sm:not-sr-only">Última</span>
            <ChevronsRight aria-hidden="true" size={18} className="shrink-0" />
          </Button>
        </div>
        <form data-page-jump noValidate onSubmit={handleJump} className="flex items-center gap-2">
          <label htmlFor={inputId} className="text-small text-ink-muted">Ir a la página</label>
          <input
            id={inputId}
            type="text"
            inputMode="numeric"
            autoComplete="off"
            value={pageInput}
            onChange={(e) => {
              setPageInput(e.target.value);
              setJumpError('');
            }}
            aria-invalid={jumpError ? 'true' : undefined}
            aria-describedby={jumpError ? `${inputId}-error` : undefined}
            className={fieldControlClass({ hasError: !!jumpError, className: 'h-11 w-20' })}
          />
          <Button type="submit" variant="secondary">Ir</Button>
        </form>
      </div>
      {jumpError && <p id={`${inputId}-error`} role="alert" className={FIELD_ERROR}>{jumpError}</p>}
    </nav>
  );
};

export default Pagination;
