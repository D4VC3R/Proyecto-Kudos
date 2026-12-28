import clsx from 'clsx';
import { Link } from 'react-router-dom';
import Avatar from '../../components/ui/Avatar.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { buildItemUrl } from '../../lib/search.js';
import ItemThumb from '../items/ItemThumb.jsx';

const Portrait = ({ curiosity: { user, item, category }, avatarClassName, posterClassName }) => (user
  ? <Avatar src={user.avatar} className={clsx('bg-line', avatarClassName)} />
  : <ItemThumb item={{ ...item, category }} className={clsx('aspect-poster rounded-sm', posterClassName)} />);

// El enlace ocupa toda la curiosidad, también la imagen.
const Protagonist = ({ curiosity: { user, item, category }, className }) => (
  <Link
    to={user ? `/u/${user.username}` : buildItemUrl({ ...item, category })}
    className={clsx('line-clamp-2 rounded-sm font-semibold wrap-anywhere underline-offset-3 after:absolute after:inset-0 hover:underline', FOCUS_RING, className)}
  >
    {(user ?? item).name}
  </Link>
);

// Una nota media va en un sello, como en las fichas; un recuento, en cifra suelta.
const Figure = ({ curiosity: { unit, figure, caption }, className, figureClassName }) => (
  <p className={clsx('flex', className)}>
    <b className={clsx(
      'shrink-0 font-display font-semibold leading-none tabular-nums',
      unit === 'average' && 'grid aspect-square place-content-center rounded-full border-2 border-stamp p-2 -rotate-6',
      figureClassName,
    )}>
      {figure}
    </b>
    <span className="text-caption text-ink-muted">{caption}</span>
  </p>
);

// `isTall`: con pocas curiosidades al lado de la lista, crece en vertical para llenar la columna.
const Lead = ({ curiosity, isTall }) => (
  <div className={clsx('relative flex items-center gap-5 @md:gap-7', isTall && 'lg:flex-col lg:items-start')}>
    <Portrait
      curiosity={curiosity}
      avatarClassName={clsx('h-28 w-28', isTall ? 'lg:h-40 lg:w-40' : '@md:h-36 @md:w-36')}
      posterClassName={clsx('w-28 -rotate-3', isTall ? 'lg:w-40' : '@md:w-36')}
    />
    <div className="flex min-w-0 flex-col items-start gap-2">
      <p className="font-display text-h2">{curiosity.title}</p>
      <Figure curiosity={curiosity} className="items-center gap-2.5" figureClassName="text-display" />
      <Protagonist curiosity={curiosity} />
    </div>
  </div>
);

// En la tira del móvil y a media columna, la cifra va junto a la imagen y el texto debajo; a lo ancho, todo en una línea.
const Mention = ({ curiosity }) => (
  <li className="@container relative w-44 shrink-0 snap-start border-line max-md:border-l max-md:pl-4 max-md:first:border-l-0 max-md:first:pl-0 md:w-auto md:border-t md:pt-4 md:nth-[3n]:col-span-2 md:nth-[3n+1]:last:col-span-2">
    <div className="grid grid-cols-[auto_1fr] items-center gap-x-3 gap-y-2.5 @3xs:grid-cols-[auto_1fr_auto]">
      <Portrait curiosity={curiosity} avatarClassName="h-14 w-14" posterClassName="w-12 rotate-3" />
      <Figure
        curiosity={curiosity}
        className="flex-col items-start gap-1 @3xs:order-last @3xs:items-end @3xs:text-right"
        figureClassName="text-3xl"
      />
      <div className="col-span-2 min-w-0 @3xs:col-span-1">
        <p className="font-display text-lg font-semibold leading-tight tracking-tight">{curiosity.title}</p>
        <Protagonist curiosity={curiosity} className="mt-1 text-small" />
      </div>
    </div>
  </li>
);

const Specialist = ({ curiosity }) => {
  const Icon = resolveCategoryIcon(curiosity.category);

  return (
    <li className="relative flex items-center gap-3">
      <span className="relative">
        <Portrait curiosity={curiosity} avatarClassName="block h-11 w-11" />
        <span aria-hidden="true" className="absolute -bottom-1 -right-1 grid h-6 w-6 place-items-center rounded-full bg-kudos text-on-kudos">
          <Icon size={14} />
        </span>
      </span>
      <div className="min-w-0 text-caption text-ink-muted">
        <p className="font-display text-small font-semibold leading-tight text-ink">{curiosity.title}</p>
        <Protagonist curiosity={curiosity} className="text-ink" />
        <p>{curiosity.figure} {curiosity.caption}</p>
      </div>
    </li>
  );
};

// Curiosidades de un ranking: la primera, en grande, y las demás, en parejas con una a lo ancho entre ellas. En el móvil
// las demás van en una tira horizontal, para no alargar la página; a todo el ancho de la banda, al lado de la primera.
export const Mentions = ({ lead, others, isTall }) => (
  <>
    <h3 className="mb-5 text-caption font-semibold uppercase tracking-widest text-kicker">Menciones especiales</h3>
    <div className="grid grid-cols-1 gap-x-10 gap-y-7 @3xl:grid-cols-2 @3xl:items-start">
      <Lead curiosity={lead} isTall={isTall} />
      {others.length > 0 && (
        <ul className="scroll-track -mx-5 flex snap-x scroll-px-5 gap-4 overflow-x-auto px-5 pb-2.5 md:mx-0 md:grid md:grid-cols-2 md:gap-x-6 md:overflow-visible md:p-0">
          {others.map((curiosity) => <Mention key={curiosity.key} curiosity={curiosity} />)}
        </ul>
      )}
    </div>
  </>
);

// Quien más vota en cada categoría, para cerrar la banda.
export const Specialists = ({ curiosities }) => (
  <ul className="mt-7 grid gap-4 border-t border-line pt-6 sm:grid-cols-2 lg:auto-cols-fr lg:grid-flow-col lg:grid-cols-none">
    {curiosities.map((curiosity) => <Specialist key={curiosity.category.id} curiosity={curiosity} />)}
  </ul>
);
