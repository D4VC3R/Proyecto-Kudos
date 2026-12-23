import React, { useRef } from 'react';
import clsx from 'clsx';
import PodiumItem from './PodiumItem.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import { buildItemUrl } from '../../lib/search.js';

// Ranking de una categoría como banda (la de la portada). No es una caja con scroll interno, para no
// anidar desplazamientos: se pagina como el ranking de usuarios.
const Ranking = ({ title, items = [], categorySlug, meta, onPageChange, isChangingPage = false }) => {
  const sectionRef = useRef(null);

  // La paginación queda debajo de la lista: al cambiar de página se vuelve al principio de la banda.
  const handlePageChange = (page) => {
    onPageChange(page);
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    sectionRef.current?.scrollIntoView({ block: 'start', behavior: reduceMotion ? 'auto' : 'smooth' });
  };

  // Los ítems del ranking no traen su posición: sale de la página y del tamaño de página.
  const offset = meta ? (meta.current_page - 1) * meta.per_page : 0;

  return (
    <section
      ref={sectionRef}
      aria-labelledby="category-ranking"
      data-ranking-band
      data-title-top
      className="home-ranking relative grid scroll-mt-20 grid-cols-1 gap-6 overflow-hidden rounded-md bg-band px-5 pb-7 pt-8 text-ink md:grid-cols-band md:items-start md:gap-10 md:px-10 md:pb-8 md:pt-10"
    >
      <div>
        <p className="text-caption font-semibold uppercase tracking-widest text-kicker">Ranking</p>
        <h2 id="category-ranking" className="font-display text-h2">Top {title}</h2>
        <p className="mt-2 max-w-md text-ink-muted">Ordenado por la nota media de quienes votan.</p>
      </div>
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
    </section>
  );
};

export default Ranking;
