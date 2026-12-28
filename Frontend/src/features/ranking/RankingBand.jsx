import clsx from 'clsx';

// Banda de un ranking (portada, categoría y usuarios). La nombra el título con ese `id`, que va entre sus hijos.
const RankingBand = ({ ref, id, className, children }) => (
  <section
    ref={ref}
    aria-labelledby={id}
    className={clsx('home-ranking relative scroll-mt-20 overflow-hidden rounded-md bg-band px-5 pb-7 pt-8 text-ink md:px-10 md:pb-8 md:pt-10', className)}
  >
    {children}
  </section>
);

export default RankingBand;
