import React from 'react';

// Contenedor de una entrada en cascada: sus hijos directos (`StaggerItem`) aparecen uno tras otro. El retraso de cada
// uno lo pone `[data-stagger]` en `index.css`.
const StaggerGrid = ({children, className = '', ...props}) => {
    return (
        <div data-stagger className={className} {...props}>
            {children}
        </div>
    );
};

export default StaggerGrid;
