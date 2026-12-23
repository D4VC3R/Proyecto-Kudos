// Tecla de atajo que se pinta dentro de un botón: toma el color del texto del botón. En el móvil no hay teclado.
const Kbd = ({ children }) => (
  <kbd className="hidden rounded border border-current px-1 py-0.5 text-caption font-semibold leading-none sm:inline-block">
    {children}
  </kbd>
);

export default Kbd;
