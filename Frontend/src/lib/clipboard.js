import toast from 'react-hot-toast';

/** Copia un texto y avisa de cómo ha ido. */
export const copyText = async (text, successMessage, errorMessage) => {
  try {
    await navigator.clipboard.writeText(text);
    toast.success(successMessage);
  } catch {
    toast.error(errorMessage);
  }
};
