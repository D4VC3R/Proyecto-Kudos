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
 * Campos con un error que no estaba antes (nuevo o con otro mensaje), en el orden del formulario.
 *
 * @param {Record<string, string>} previous Mensajes anteriores (`getFieldErrorMessages`).
 * @param {Record<string, string>} current Mensajes actuales.
 * @returns {string[]} Nombres de los campos.
 */
export const getNewErrorFields = (previous, current) => Object.entries(current)
  .filter(([name, message]) => previous[name] !== message)
  .map(([name]) => name);

/**
 * Une los errores en un solo texto para la región `aria-live`, cada uno con la etiqueta de su campo delante
 * (si la tiene) para saber a qué campo se refiere sin el foco en él.
 *
 * @param {{label?: string, message: string}[]} entries
 * @returns {string}
 */
export const formatErrorAnnouncement = (entries) => entries
  .map(({ label, message }) => {
    const text = message.trim().replace(/[.\s]+$/, '');
    const name = label?.trim();
    return name ? `${name}: ${text}` : text;
  })
  .join('. ');
