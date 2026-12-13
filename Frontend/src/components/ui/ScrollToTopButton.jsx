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
    window.scrollTo({
      top: 0,
      behavior: 'smooth',
    });
  };

  // Siempre montado: aparece y se va con una transición CSS. Oculto lleva `invisible`, que lo saca del orden de
  // tabulación y del árbol de accesibilidad; `visibility` cambia al final de la salida, así que se ve cómo se va.
  return (
    <button
      type="button"
      onClick={scrollToTop}
      aria-label="Volver arriba"
      className={clsx(
        'fixed bottom-8 right-8 z-50 flex h-12 w-12 items-center justify-center rounded-full bg-accent text-on-accent shadow-raised transition-[opacity,transform,visibility] hover:bg-accent/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2',
        isVisible ? 'visible scale-100 opacity-100 duration-300 ease-pop' : 'invisible scale-75 opacity-0 duration-200 ease-in',
      )}
    >
      <ArrowUp size={24} aria-hidden="true" />
    </button>
  );
};

export default ScrollToTopButton;
