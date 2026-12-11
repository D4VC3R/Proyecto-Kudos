// Lógica pura del patrón combobox de ARIA (buscador global). Sin React, para probarla con node.

// Índice cuando no hay ninguna opción activa.
export const NO_ACTIVE_OPTION = -1;

// Opción activa tras pulsar `key` con `optionCount` opciones.
// ↓ desde ninguna va a la primera y ↑ a la última; en los extremos da la vuelta.
// Con otra tecla devuelve el índice actual; un índice fuera de rango cuenta como "ninguna".
export const getNextActiveIndex = (key, activeIndex, optionCount) => {
  if (!Number.isInteger(optionCount) || optionCount <= 0) return NO_ACTIVE_OPTION;
  const current = Number.isInteger(activeIndex) && activeIndex >= 0 && activeIndex < optionCount
    ? activeIndex
    : NO_ACTIVE_OPTION;
  if (key === 'ArrowDown') return current === NO_ACTIVE_OPTION ? 0 : (current + 1) % optionCount;
  if (key === 'ArrowUp') return current === NO_ACTIVE_OPTION ? optionCount - 1 : (current - 1 + optionCount) % optionCount;
  return current;
};

// Opción activa, o null si no hay ninguna (entonces Enter va a /buscar).
export const getActiveOption = (options, activeIndex) => {
  if (!Array.isArray(options) || !Number.isInteger(activeIndex) || activeIndex < 0) return null;
  return options[activeIndex] ?? null;
};

// id de la opción `index` del listbox, para aria-activedescendant.
export const getOptionId = (listboxId, index) => `${listboxId}-option-${index}`;

// Indica si las opciones del desplegable son del texto escrito y se pueden activar con ↑/↓ (y abrir con Enter).
// No lo son mientras llegan las de un término nuevo (isFetching: con keepPreviousData se siguen viendo las antiguas)
// ni mientras el texto escrito no ha pasado el debounce. Así Enter no abre un resultado antiguo.
export const areOptionsCurrent = ({ isFetching, inputTerm, resultsTerm }) =>
  !isFetching && resultsTerm !== undefined && inputTerm === resultsTerm;

// Texto de la región aria-live del buscador. Vacío con el desplegable cerrado.
export const getSearchStatusMessage = ({ isOpen, isFetching, isError, resultCount }) => {
  if (!isOpen) return '';
  if (isFetching) return 'Buscando…';
  if (isError) return 'No se ha podido buscar. Inténtalo de nuevo.';
  if (!Number.isInteger(resultCount) || resultCount <= 0) return 'Sin resultados';
  return resultCount === 1 ? '1 resultado' : `${resultCount} resultados`;
};
