import { formatCount } from './formatters.js';

// Indica si un valor es un texto con contenido: no nulo, string y no vacío tras trim().
export const hasText = (value) => typeof value === 'string' && value.trim() !== '';

export const formatTitles = (count) => (count === 1 ? '1 título' : `${formatCount(count)} títulos`);

export const formatMissingTitles = (count) => `${count === 1 ? 'Te falta' : 'Te faltan'} ${formatTitles(count)}`;

export const formatDays = (count) => (count === 1 ? '1 día' : `${formatCount(count)} días`);
