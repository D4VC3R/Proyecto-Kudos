import { useRef } from 'react';
import clsx from 'clsx';
import PodiumItem from './PodiumItem.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import { prefersReducedMotion } from '../../hooks/useReducedMotion.js';
import RankingBand from './RankingBand.jsx';
import { buildItemUrl } from '../../lib/search.js';

// Ranking de una categoría como banda (la de la portada). No es una caja con scroll interno, para no
// anidar desplazamientos: se pagina como el ranking de usuarios.
const Ranking = ({ title, items = [], categorySlug, meta, onPageChange, isChangingPage = false }) => {
  const sectionRef = useRef(null);

  // La paginación queda debajo de la lista: al cambiar de página se vuelve al principio de la banda.
  const handlePageChange = (page) => {
    onPageChange(page);
    sectionRef.current?.scrollIntoView({ block: 'start', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
  };

  // Los ítems del ranking no traen su posición: sale de la página y del tamaño de página.
  const offset = meta ? (meta.current_page - 1) * meta.per_page : 0;

  return (
    <RankingBand
      ref={sectionRef}
      id="category-ranking"
      kicker="Ranking"
      title={`Top ${title}`}
      description="Ordenado por la nota media de quienes votan."
      isTitleTop
    >
      <div
        aria-busy={isChangingPage || undefined}
        className={clsx('transition-opacity duration-300', isChangingPage && 'pointer-events-none opacity-60')}
      >
        {items.length === 0 ? (
          <p className="text-ink-muted">Todavía no hay ítems en el ranking.</p>
        ) : (
          <ol>
            {items.map((item, index) => (
              <PodiumItem
                key={item.id}
                item={item}
                rank={offset + index + 1}
                // Los ítems del ranking no traen `category`, así que el slug llega aparte.
                to={buildItemUrl({ id: item.id, category: { slug: categorySlug } })}
              />
            ))}
          </ol>
        )}
        <Pagination meta={meta} onPageChange={handlePageChange} />
      </div>
    </RankingBand>
  );
};

export default Ranking;
