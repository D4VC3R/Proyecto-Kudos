import React from 'react';
import clsx from 'clsx';

// Componente que envuelve cualquier contenido para crear una animación de entrada para algunas páginas: aparece y sube.
// Es CSS (`animate-fade-up`), así que la regla global de `prefers-reduced-motion` la frena.
const FadeUp = ({ children, className = '' }) => {
    return (
        <div className={clsx('animate-fade-up', className)}>
            {children}
        </div>
    );
};

export default FadeUp;
