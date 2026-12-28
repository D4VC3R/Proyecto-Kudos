import { useState } from 'react';
import clsx from 'clsx';
import Avatar from '../../components/ui/Avatar.jsx';
import { useArrivalTransition } from '../../hooks/useArrivalTransition.js';

/**
 * Foto de la página de una persona. `preview` indica que todavía es la que venía en la ficha del ítem. Al llegar desde
 * ella, la miniatura que ya enseñaba se queda debajo, y la grande se pinta encima cuando ha cargado entera.
 */
const PersonPhoto = ({ photo, preview }) => {
  const { arrivedWithTransition, imageStyle } = useArrivalTransition();
  const [fromItem] = useState(preview || arrivedWithTransition);
  const [loaded, setLoaded] = useState(false);
  const thumb = fromItem ? photo?.thumb : null;

  return (
    <div className="relative h-32 w-32 shrink-0 md:h-44 md:w-44" style={imageStyle}>
      {/* Se decodifica antes de pintar: si no, la transición podría capturar el hueco vacío. */}
      {thumb && <Avatar src={thumb} className="absolute inset-0 bg-line" loading="eager" decoding="sync" />}
      <Avatar
        src={photo?.large}
        className={clsx('absolute inset-0', thumb ? ['transition-opacity duration-250 ease-soft', !loaded && 'opacity-0'] : 'bg-line')}
        loading="eager"
        fetchPriority="high"
        onLoad={() => setLoaded(true)}
      />
    </div>
  );
};

export default PersonPhoto;
