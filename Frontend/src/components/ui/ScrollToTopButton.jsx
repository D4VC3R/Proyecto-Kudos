import React, { useState, useEffect } from 'react';
import clsx from 'clsx';
import { ArrowUp } from 'lucide-react';

const ScrollToTopButton = ({ threshold = 800 }) => {
  const [isVisible, setIsVisible] = useState(false);

  useEffect(() => {
    const toggleVisibility = () => {
      if (window.scrollY > threshold) {
        setIsVisible(true);
      } else {
        setIsVisible(false);
      }
    };

    window.addEventListener('scroll', toggleVisibility);

    // evita fugas de memoria al desmontar
    return () => window.removeEventListener('scroll', toggleVisibility);
  }, [threshold]);

  const scrollToTop = () => {
    // Un `smooth` pedido por código no lo cambia ningún CSS: con movimiento reducido se salta arriba sin desplazarse.
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({
      top: 0,
      behavior: reduceMotion ? 'auto' : 'smooth',
    });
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
        'fixed bottom-above-nav right-8 z-50 flex h-12 w-12 items-center justify-center rounded-full bg-accent text-on-accent shadow-raised transition-[opacity,scale,visibility] hover:bg-accent/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2',
        isVisible ? 'visible scale-100 opacity-100 duration-300 ease-pop' : 'invisible motion-safe:scale-75 opacity-0 duration-200 ease-in',
      )}
    >
      <ArrowUp size={24} aria-hidden="true" />
    </button>
  );
};

export default ScrollToTopButton;
