import { UserCircle } from 'lucide-react';
import clsx from 'clsx';
import StorageImage from './StorageImage.jsx';

/**
 * Foto redonda de una persona. `className` da el tamaño y el fondo; sin `alt` es decorativa, para cuando el nombre va al
 * lado. `style` va al círculo; las demás props son las de `StorageImage`.
 */
const Avatar = ({ src, alt = '', className, style, ...props }) => (
  <span className={clsx('shrink-0 overflow-hidden rounded-full', className)} style={style}>
    <StorageImage src={src} alt={alt} className="h-full w-full" fallbackIcon={UserCircle} {...props} />
  </span>
);

export default Avatar;
