import clsx from 'clsx';

// Nivel de una persona del ranking, junto a su nombre.
const LevelName = ({ level, className }) => (
  <span className={clsx('text-caption leading-none text-ink-muted', className)}>
    <span className="sr-only">Nivel: </span>
    {level.name}
  </span>
);

export default LevelName;
