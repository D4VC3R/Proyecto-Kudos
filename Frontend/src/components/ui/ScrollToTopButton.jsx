import { useState, useEffect } from 'react';
import clsx from 'clsx';
import { ArrowUp } from 'lucide-react';
import { prefersReducedMotion } from '../../hooks/useReducedMotion.js';
import { FOCUS_RING } from './styles.js';

// Cuánto hay que bajar, en píxeles, para que salga el botón.
const SCROLL_THRESHOLD = 800;

const ScrollToTopButton = () => {
  const [isVisible, setIsVisible] = useState(false);

  useEffect(() => {
    const toggleVisibility = () => setIsVisible(window.scrollY > SCROLL_THRESHOLD);

    window.addEventListener('scroll', toggleVisibility);

    return () => window.removeEventListener('scroll', toggleVisibility);
  }, []);

  const scrollToTop = () => {
    // Un `smooth` pedido por código no lo cambia ningún CSS: con movimiento reducido se salta arriba sin desplazarse.
    window.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
  };

  // Siempre montado: aparece y se va con una transición CSS. Oculto lleva `invisible`, que lo saca del orden de
  // tabulación y del árbol de accesibilidad; `visibility` cambia al final de la salida, así que se ve cómo se va.
  // Con movimiento reducido no crece ni encoge: solo se funde.
  return (
    <button
      type="button"
      onClick={scrollToTop}
      aria-label="Volver arriba"
      className={clsx(
        'fixed bottom-above-nav right-8 z-50 flex h-12 w-12 items-center justify-center rounded-full bg-accent text-on-accent shadow-raised transition-[opacity,scale,visibility] hover:bg-accent/90',
        FOCUS_RING,
        isVisible ? 'visible scale-100 opacity-100 duration-300 ease-pop' : 'invisible motion-safe:scale-75 opacity-0 duration-200 ease-in',
      )}
    >
      <ArrowUp size={24} aria-hidden="true" />
    </button>
  );
};

export default ScrollToTopButton;
