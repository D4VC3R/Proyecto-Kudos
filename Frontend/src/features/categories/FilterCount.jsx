// Cuántos valores activos tiene un filtro, dentro del botón que lo abre. Sin ninguno no se pinta.
const FilterCount = ({ count }) => count > 0 && (
  <span className="h-5 min-w-5 shrink-0 rounded-full bg-accent px-1 text-center text-caption font-bold leading-5 text-on-accent">
    <span className="sr-only">, activos: </span>
    {count}
  </span>
);

export default FilterCount;
