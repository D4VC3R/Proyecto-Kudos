import { Search } from 'lucide-react';
import { twMerge } from '../../../lib/twMerge.js';
import Avatar from '../../ui/Avatar.jsx';
import ItemThumb from '../../../features/items/ItemThumb.jsx';
import { useGlobalSearch } from './useGlobalSearch.js';
import { getOptionId } from './combobox.js';
import { FOCUS_RING } from '../../ui/styles.js';

// `inline`: los resultados van a continuación del campo, dentro del panel que lo contiene, en vez de en un desplegable.
const GlobalSearch = ({ className = '', onNavigate, inputRef, inline = false }) => {
  const { state, actions } = useGlobalSearch({ onNavigate, inputRef });

  return (
    <form role="search" onSubmit={actions.handleSubmit} onBlur={actions.handleBlur} className={twMerge('relative w-full', className)}>
      <Search
        size={18}
        aria-hidden="true"
        className="pointer-events-none absolute left-3 top-5 -translate-y-1/2 text-ink-muted"
      />
      <input
        ref={state.inputRef}
        type="search"
        value={state.searchInput}
        onChange={actions.handleChange}
        onFocus={actions.handleFocus}
        onKeyDown={actions.handleKeyDown}
        placeholder="Buscar en Kudos..."
        role="combobox"
        aria-autocomplete="list"
        aria-expanded={state.isListboxOpen}
        aria-controls={state.isListboxOpen ? state.listboxId : undefined}
        aria-activedescendant={state.activeOptionId}
        aria-label="Buscar en Kudos"
        aria-keyshortcuts="Control+K Meta+K"
        autoComplete="off"
        enterKeyHint="search"
        className={`h-10 w-full rounded-sm border border-line-strong bg-surface pl-9 pr-3 text-small text-ink text-ellipsis placeholder:text-ink-muted ${FOCUS_RING}`}
      />
      {/* Región viva: anuncia "Buscando…", "Sin resultados" o el número de resultados al lector de pantalla. */}
      <p role="status" aria-live="polite" aria-atomic="true" className="sr-only">{state.statusMessage}</p>

      {state.isOpen && (
        // El preventDefault evita que el input pierda el foco al hacer clic en el desplegable (el foco se queda en el combobox).
        <div
          className={inline ? 'mt-2' : 'absolute right-0 top-full z-50 mt-2 w-full min-w-72 rounded-md border border-line bg-surface p-1.5 shadow-raised'}
          onMouseDown={(e) => e.preventDefault()}
        >
          {state.isLoading ? (
            <p className="px-2.5 py-2 text-small text-ink-muted">Buscando...</p>
          ) : state.isError ? (
            <p className="px-2.5 py-2 text-small text-ink-muted">No se ha podido buscar. Inténtalo de nuevo.</p>
          ) : state.results.length === 0 ? (
            <p className="px-2.5 py-2 text-small text-ink-muted">No hay resultados para «{state.term}».</p>
          ) : (
            <ul id={state.listboxId} role="listbox" aria-label="Resultados de la búsqueda" className="grid grid-cols-1 gap-0.5">
              {state.results.map((option, index) => {
                const isActive = index === state.activeIndex;
                return (
                  <li
                    key={option.id}
                    id={getOptionId(state.listboxId, index)}
                    role="option"
                    aria-selected={isActive}
                    onClick={() => actions.handleResultClick(option)}
                    className={twMerge(
                      'flex w-full cursor-pointer items-center gap-3 rounded-sm px-2.5 py-2 text-left hover:bg-line/60',
                      isActive && 'bg-line/60 ring-2 ring-inset ring-accent'
                    )}
                  >
                    {option.person
                      ? <Avatar src={option.person.photo?.thumb} className="h-8 w-8 bg-line" />
                      : <ItemThumb item={option.item} className="h-12 w-8 rounded-sm" />}
                    <div className="min-w-0">
                      <p className="truncate text-small font-semibold text-ink">{option.name}</p>
                      {option.detail && <p className="truncate text-caption text-ink-muted">{option.detail}</p>}
                    </div>
                  </li>
                );
              })}
            </ul>
          )}

          <div className="mt-1.5 border-t border-line pt-1.5">
            <button
              type="submit"
              onKeyDown={actions.handleSeeAllKeyDown}
              className={`block w-full rounded-sm p-2.5 text-left text-small font-semibold text-accent hover:bg-line/60 ${FOCUS_RING}`}
            >
              Ver todos los resultados
            </button>
          </div>
        </div>
      )}
    </form>
  );
};

export default GlobalSearch;
