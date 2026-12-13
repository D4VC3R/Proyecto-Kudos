import { useState, useEffect } from 'react';
import { ImageOff } from 'lucide-react';
import { getStorageUrl } from '../../lib/formatters.js';

// `srcSet` y `sizes` van tal cual al `<img>` (con las URL ya completas); `src` sigue siendo la ruta del almacenamiento.
const StorageImage = ({src, srcSet, sizes, alt = "Imagen", className = "", fallbackIcon: FallbackIcon = ImageOff, fallback, onError, loading = 'lazy', decoding = 'async', fetchPriority, ...props}) => {
  const initialSrc = getStorageUrl(src);
  const [hasError, setHasError] = useState(!initialSrc);
  const [imgSrc, setImgSrc] = useState(initialSrc);

  useEffect(() => {
    const newSrc = getStorageUrl(src);
    setImgSrc(newSrc);
    setHasError(!newSrc);
  }, [src]);


  if (hasError) {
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
      src={imgSrc}
      srcSet={srcSet}
      sizes={sizes}
      alt={alt}
      className={`object-cover ${className}`}
      loading={loading}
      decoding={decoding}
      // React 18 no reconoce `fetchPriority` y solo pasa el atributo tal cual si va en minúsculas. Es una mejora
      // progresiva: el navegador que no lo admite lo ignora y aplica su prioridad de siempre.
      fetchpriority={fetchPriority}
      onError={(event) => {
        setHasError(true);
        onError?.(event);
      }}
      {...props}
    />
  );
};

export default StorageImage;
