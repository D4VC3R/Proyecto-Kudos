import toast from 'react-hot-toast';

/** Abre el menú de compartir del sistema con un texto y un enlace. Solo si existe `navigator.share`. */
export const shareLink = async (data) => {
  try {
    await navigator.share(data);
  } catch (error) {
    // Cerrar el menú del sistema sin compartir también rechaza la promesa.
    if (error.name !== 'AbortError') toast.error('No se ha podido compartir. Copia el enlace.');
  }
};
