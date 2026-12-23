import React from 'react';
import { LazyMotion, MotionConfig, domMax } from 'motion/react';

// Ámbito de lo que se sigue animando con motion: el arrastre (la votación y el orden de las listas) y la recompensa
// diaria. Solo lo montan piezas que se cargan bajo demanda, así que motion no viaja en la carga inicial; dentro se usan
// los componentes `m`, que toman las funciones de `LazyMotion` (`domMax`, porque hay arrastre y animaciones de layout).
// `Reorder` es la excepción: por dentro usa `motion`, con todas las funciones, pero solo lo carga la edición de listas.
// motion anima por JS, así que `prefers-reduced-motion` no le llega por CSS: `reducedMotion="user"` desactiva las
// animaciones de transformación cuando el sistema lo pide y deja las de opacidad.
const MotionScope = ({ children }) => (
  <LazyMotion features={domMax}>
    <MotionConfig reducedMotion="user">{children}</MotionConfig>
  </LazyMotion>
);

export default MotionScope;
