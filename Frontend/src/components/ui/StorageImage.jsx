import { useState } from 'react';
import { ImageOff } from 'lucide-react';
import { getStorageUrl } from '../../lib/formatters.js';

// `srcSet` y `sizes` van tal cual al `<img>` (con las URL ya completas); `src` sigue siendo la ruta del almacenamiento.
const StorageImage = ({src, srcSet, sizes, alt = "Imagen", className = "", fallbackIcon: FallbackIcon = ImageOff, fallback, onError, loading = 'lazy', decoding = 'async', fetchPriority, ...props}) => {
  const url = getStorageUrl(src);
  // La URL que ha fallado, y no un sí o no: con otra imagen se vuelve a intentar.
  const [failedUrl, setFailedUrl] = useState(null);

  if (!url || failedUrl === url) {
    // Si quien llama aporta su propio fallback (p. ej. el placeholder de un ítem), lo usamos en lugar del icono.
    if (fallback) return fallback;
    return (
      <div
        className={`flex items-center justify-center bg-line text-ink-muted ${className}`}
        {...props}
      >
        <FallbackIcon size={32} strokeWidth={1.5} />
      </div>
    );
  }

  return (
    <img
      src={url}
      srcSet={srcSet}
      sizes={sizes}
      alt={alt}
      className={`object-cover ${className}`}
      loading={loading}
      decoding={decoding}
      // Mejora progresiva: el navegador que no admite `fetchpriority` lo ignora y aplica su prioridad de siempre.
      fetchPriority={fetchPriority}
      onError={(event) => {
        setFailedUrl(url);
        onError?.(event);
      }}
      {...props}
    />
  );
};

export default StorageImage;
