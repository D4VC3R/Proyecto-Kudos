import React from 'react';
import { LazyMotion, MotionConfig, domMax } from 'motion/react';

// Ámbito de lo que se sigue animando con motion: el arrastre (la votación y el orden de las listas) y la recompensa
// diaria. Solo lo montan piezas que se cargan bajo demanda, así que motion no viaja en la carga inicial; dentro se usan
// los componentes `m`, que toman las funciones de `LazyMotion` (`domMax`, porque hay arrastre y animaciones de layout).
// `Reorder` es la excepción: por dentro usa `motion`, con todas las funciones, pero solo lo carga la edición de listas.
// El CSS global de prefers-reduced-motion no frena a motion (anima por JS): `reducedMotion="user"` desactiva las
// animaciones de transformación cuando el sistema lo pide.
const MotionScope = ({ children }) => (
  <LazyMotion features={domMax}>
    <MotionConfig reducedMotion="user">{children}</MotionConfig>
  </LazyMotion>
);

export default MotionScope;
