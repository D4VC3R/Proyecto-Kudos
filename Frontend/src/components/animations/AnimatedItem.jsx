import React from 'react';

// Envuelve cada ítem votable para que entre con un efecto de profundidad al cambiar de ítem. Quien lo usa le da
// `key={item.id}`: con un ítem nuevo se monta de nuevo y la animación (`animate-zoom-in`, CSS) se repite.
const AnimatedItem = ({ children }) => {
    return (
        <div className="w-full flex justify-center animate-zoom-in">
            {children}
        </div>
    );
};

export default AnimatedItem;
