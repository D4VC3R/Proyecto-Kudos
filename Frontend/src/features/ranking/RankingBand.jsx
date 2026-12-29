import clsx from 'clsx';
import { BAND_PADDING } from './rankingStyles.js';

// Banda de un ranking (portada, categoría y usuarios). La nombra el título con ese `id`, que va entre sus hijos.
const RankingBand = ({ ref, id, className, children }) => (
  <section
    ref={ref}
    aria-labelledby={id}
    className={clsx('home-ranking relative scroll-mt-20 overflow-hidden rounded-md bg-band text-ink', BAND_PADDING, className)}
  >
    {children}
  </section>
);

export default RankingBand;
