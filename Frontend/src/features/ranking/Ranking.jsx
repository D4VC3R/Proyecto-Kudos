import { useRef } from 'react';
import clsx from 'clsx';
import Pagination from '../../components/ui/Pagination.jsx';
import { prefersReducedMotion } from '../../hooks/useReducedMotion.js';
import ItemThumb from '../items/ItemThumb.jsx';
import ScoreStamp from '../items/ScoreStamp.jsx';
import ItemRankingRow from './ItemRankingRow.jsx';
import Podium from './Podium.jsx';
import RankingBand from './RankingBand.jsx';
import RankingColumns from './RankingColumns.jsx';
import { formatScore } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';

// Ranking de una categoría como banda (la de la portada). No es una caja con scroll interno, para no
// anidar desplazamientos: se pagina como el ranking de usuarios.
const Ranking = ({ category, items, meta, curiosities, onPageChange, isChangingPage }) => {
  const sectionRef = useRef(null);

  // La paginación queda debajo de la lista: al cambiar de página se vuelve al principio de la banda.
  const handlePageChange = (page) => {
    onPageChange(page);
    sectionRef.current?.scrollIntoView({ block: 'start', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
  };

  // Los ítems del ranking no traen su posición, que sale de la página y del tamaño de página, ni su categoría, que hace
  // falta para el enlace y para la imagen de los que no tienen carátula.
  const offset = meta ? (meta.current_page - 1) * meta.per_page : 0;
  const entries = items.map((item, index) => ({ ...item, category, rank: offset + index + 1 }));
  const podium = entries.filter(({ rank }) => rank <= 3);
  const rows = entries.filter(({ rank }) => rank > 3);

  return (
    <RankingBand ref={sectionRef} id="category-ranking">
      {/* A todo el ancho cabe sobre el segundo peldaño, que es más bajo que el primero. */}
      <h2 id="category-ranking" className={clsx('font-display text-h2', podium.length > 0 ? 'mb-5 lg:-mb-9' : 'mb-2')}>
        Top {category.name}
      </h2>
      <div
        aria-busy={isChangingPage || undefined}
        className={clsx('transition-opacity duration-300', isChangingPage && 'pointer-events-none opacity-60')}
      >
        {items.length === 0 && <p className="text-ink-muted">Todavía no hay ítems en el ranking.</p>}
        {podium.length > 0 && (
          <Podium
            shape="poster"
            entries={podium.map((item) => ({
              id: item.id,
              rank: item.rank,
              name: item.name,
              to: buildItemUrl(item),
              image: <ItemThumb item={item} className="rounded-sm" />,
              figure: <ScoreStamp score={formatScore(item.rating_avg)} className="@3xl:px-2.5 @3xl:text-2xl @3xl:leading-none" />,
            }))}
          />
        )}
        <RankingColumns curiosities={curiosities} hasList={rows.length > 0}>
          <ol>{rows.map((item) => <ItemRankingRow key={item.id} item={item} />)}</ol>
          <Pagination meta={meta} onPageChange={handlePageChange} />
        </RankingColumns>
      </div>
    </RankingBand>
  );
};

export default Ranking;
