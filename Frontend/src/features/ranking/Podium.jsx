import clsx from 'clsx';
import { Link } from 'react-router-dom';
import { FOCUS_RING } from '../../components/ui/styles.js';

// Los altos son los de `UserRankingSkeleton`.
const STEPS = {
  1: { place: 'col-start-2 min-h-52 @md:min-h-64', image: 'h-16 w-16 @md:h-24 @md:w-24', edge: 'border-kudos', medal: 'bg-kudos', delay: 6 },
  2: { place: 'col-start-1 min-h-44 @md:min-h-56', image: 'h-12 w-12 @md:h-18 @md:w-18', edge: 'border-silver', medal: 'bg-silver', delay: 3 },
  3: { place: 'col-start-3 min-h-40 @md:min-h-48', image: 'h-12 w-12 @md:h-18 @md:w-18', edge: 'border-bronze', medal: 'bg-bronze', delay: 0 },
};

// Los tres primeros de un ranking, cada uno en su peldaño. En el DOM van 1, 2 y 3, que es como se leen y se recorren con
// el teclado; solo la columna pone al primero en el centro. `image` llena el hueco que le da el peldaño y `figure` es
// la cifra por la que se ordena.
const Podium = ({ entries }) => (
  <div className="@container">
    {/* En el móvil sale un poco de los márgenes de la banda para que quepa entero un nombre de doce letras. */}
    <ol className="-mx-2.5 grid grid-cols-3 items-end gap-1 border-b border-line @md:mx-0 @md:gap-3">
      {entries.map(({ id, rank, image, name, to, figure, isMe }) => {
        const { place, image: imageSize, edge, medal, delay } = STEPS[rank];

        return (
          <li
            key={id}
            style={{ '--i': delay }}
            className={clsx(
              'relative row-start-1 flex min-w-0 flex-col items-center rounded-t-md border-t-4 bg-line/40 pb-2 pt-3 text-center motion-safe:animate-rise',
              place,
              edge,
            )}
          >
            <span className={clsx('relative grid', imageSize)}>
              {image}
              <span
                aria-hidden="true"
                className={clsx(
                  'absolute -bottom-2.5 left-1/2 grid h-6 w-6 -translate-x-1/2 place-items-center rounded-full border-2 border-canvas text-small font-bold leading-none text-on-kudos',
                  medal,
                )}
              >
                {rank}
              </span>
            </span>
            {/* Dos líneas de alto aunque el nombre ocupe una: así el peldaño no crece con un nombre largo. */}
            <div className="mb-1 mt-3.5 flex min-h-9 w-full flex-col justify-center font-display text-small font-semibold leading-tight tracking-tight @md:min-h-12 @md:px-2 @md:text-lg @md:leading-tight">
              <span className="sr-only">Puesto {rank}: </span>
              {/* El enlace ocupa todo el peldaño, también la imagen. */}
              {to ? (
                <Link
                  to={to}
                  className={clsx('rounded-sm wrap-anywhere underline-offset-3 after:absolute after:inset-0 hover:underline', isMe ? 'line-clamp-1' : 'line-clamp-2', FOCUS_RING)}
                >
                  {name}
                </Link>
              ) : <span className={clsx('wrap-anywhere', isMe ? 'line-clamp-1' : 'line-clamp-2')}>{name}</span>}
              {isMe && <span className="font-sans text-caption text-ink-muted">(tú)</span>}
            </div>
            {figure}
          </li>
        );
      })}
    </ol>
  </div>
);

export default Podium;
