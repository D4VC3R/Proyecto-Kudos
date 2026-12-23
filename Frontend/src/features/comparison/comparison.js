export const buildComparisonPath = (code) => `/comparar/${code}`;

/**
 * Código del enlace de comparación desde el que se llegó al login o al registro (`location.state.from`). `null` si se
 * vino de otra página.
 */
export const getComparisonCode = (from) => from?.pathname?.match(/^\/comparar\/([A-Za-z0-9]+)\/?$/)?.[1] ?? null;
