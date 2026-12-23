import React from 'react';
import clsx from 'clsx';

// Hijo de `StaggerGrid`: aparece y sube con el retraso que le toca por su posición (`animate-stagger`, CSS).
const StaggerItem = ({ children, className = '' }) => {
  return (
    <div className={clsx('motion-safe:animate-stagger', className)}>
      {children}
    </div>
  );
};

export default StaggerItem;
