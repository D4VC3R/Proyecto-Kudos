import clsx from 'clsx';

// Puesto de una fila del ranking: el primero, en dorado y más grande. El puesto en texto lo pone la fila.
const RankCircle = ({ rank }) => (
  <span
    aria-hidden="true"
    className={clsx(
      'grid shrink-0 place-items-center rounded-full border font-display font-semibold tabular-nums',
      rank === 1 ? 'h-16 w-16 border-on-kudos bg-kudos text-3xl text-on-kudos' : 'h-11 w-11 border-ink text-xl',
    )}
  >
    {rank}
  </span>
);

export default RankCircle;
