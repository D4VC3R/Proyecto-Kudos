import React from 'react';

// Envuelve cada ítem votable para que entre con un efecto de profundidad al cambiar de ítem. Quien lo usa le da
// `key={item.id}`: con un ítem nuevo se monta de nuevo y la animación (`animate-zoom-in`, CSS) se repite.
const AnimatedItem = ({ children }) => {
    return (
        <div className="w-full flex justify-center motion-safe:animate-zoom-in motion-reduce:animate-fade-short">
            {children}
        </div>
    );
};

export default AnimatedItem;
