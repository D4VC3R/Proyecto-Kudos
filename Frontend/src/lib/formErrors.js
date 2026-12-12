// Errores de un formulario de react-hook-form que hay que anunciar a los lectores de pantalla.

/**
 * Mensaje de error de cada campo, en el orden en que react-hook-form los guarda (el del formulario).
 *
 * @param {object} errors `formState.errors` de react-hook-form.
 * @returns {Record<string, string>} Nombre del campo → mensaje; sin los errores que no traen texto.
 */
export const getFieldErrorMessages = (errors = {}) => Object.fromEntries(
  Object.entries(errors ?? {})
    .filter(([, error]) => typeof error?.message === 'string' && error.message !== '')
    .map(([name, error]) => [name, error.message]),
);

/**
 * Mensajes que no estaban antes (un campo con un error nuevo o distinto).
 *
 * @param {Record<string, string>} previous Mensajes anteriores (`getFieldErrorMessages`).
 * @param {Record<string, string>} current Mensajes actuales.
 * @returns {string[]}
 */
export const getNewErrorMessages = (previous, current) => Object.entries(current)
  .filter(([name, message]) => previous[name] !== message)
  .map(([, message]) => message);

/**
 * Une los mensajes en un solo texto para la región `aria-live`.
 *
 * @param {string[]} messages
 * @returns {string}
 */
export const formatErrorAnnouncement = (messages) => messages
  .map((message) => message.trim().replace(/[.\s]+$/, ''))
  .join('. ');
