// Tarjetas que caben en la primera fila en el ancho mayor (seis columnas en la rejilla y en las filas de la portada).
export const FIRST_ROW_SIZE = 6;

// Prioridad de la imagen de una tarjeta. La fila que se ve al abrir la página no espera a que el navegador calcule si
// está a la vista ('eager'), y su primera tarjeta, que suele ser el LCP, además pide prioridad alta ('high'): si no, la
// miniatura LCP compite de igual a igual con el resto de imágenes. Las demás siguen siendo diferidas ('lazy').
export const getCardImagePriority = (index, isFirstRow) => {
  if (!isFirstRow || index >= FIRST_ROW_SIZE) return 'lazy';
  return index === 0 ? 'high' : 'eager';
};
