import clsx from 'clsx';

// Banda de un ranking (portada, categoría y usuarios): a un lado el título y al otro la lista. `isTitleTop` lo sube
// arriba, para las listas largas. `aside` va debajo de la descripción.
const RankingBand = ({ ref, id, kicker, title, description, aside, isTitleTop = false, children }) => (
  <section
    ref={ref}
    aria-labelledby={id}
    data-title-top={isTitleTop || undefined}
    className={clsx(
      'home-ranking relative grid scroll-mt-20 grid-cols-1 gap-6 overflow-hidden rounded-md bg-band px-5 pb-7 pt-8 text-ink md:grid-cols-band md:gap-10 md:px-10 md:pb-8 md:pt-10',
      isTitleTop ? 'md:items-start' : 'md:items-center',
    )}
  >
    <div>
      <p className="text-caption font-semibold uppercase tracking-widest text-kicker">{kicker}</p>
      <h2 id={id} className="font-display text-h2">{title}</h2>
      <p className="mt-2 max-w-md text-ink-muted">{description}</p>
      {aside}
    </div>
    {children}
  </section>
);

export default RankingBand;
