import React from 'react';
import clsx from 'clsx';

// Componente que envuelve cualquier contenido para crear una animación de entrada para algunas páginas: aparece y sube.
// Es CSS (`animate-fade-up`); con movimiento reducido, la página entra con un fundido corto, sin subir.
const FadeUp = ({ children, className = '' }) => {
    return (
        <div className={clsx('motion-safe:animate-fade-up motion-reduce:animate-fade-short', className)}>
            {children}
        </div>
    );
};

export default FadeUp;
