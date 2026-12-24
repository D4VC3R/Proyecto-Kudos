// Barra de progreso. Con el borde a cero de Tailwind, Chromium deja de aplicar `accent-color`: se pinta a mano.
const ProgressBar = (props) => (
  <progress
    className="h-3 w-full appearance-none overflow-hidden rounded-full bg-line [&::-moz-progress-bar]:bg-accent [&::-webkit-progress-bar]:bg-line [&::-webkit-progress-value]:bg-accent"
    {...props}
  />
);

export default ProgressBar;
