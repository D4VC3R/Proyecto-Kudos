import clsx from 'clsx';
import { arrangeCuriosities } from './curiosities.js';
import { Mentions, Specialists } from './RankingCuriosities.jsx';
import RankingCuriositiesSkeleton from './RankingCuriositiesSkeleton.jsx';

// Bajo el podio, la lista (`children`) y, a su lado o debajo si no cabe, las curiosidades. `curiosities` es `null`
// mientras cargan: su columna ya ocupa el sitio. Sin ninguna, la lista se queda con todo el ancho; sin lista (hasta tres
// puestos), se lo quedan ellas.
const RankingColumns = ({ curiosities, hasList, children }) => {
  const { lead, others, specialists } = arrangeCuriosities(curiosities ?? []);
  const isLoading = curiosities === null;
  const hasMentions = isLoading || lead !== null;

  return (
    <>
      <div className={clsx('grid grid-cols-1', hasList && hasMentions && 'lg:grid-cols-ranking')}>
        {hasList && <div className="@container min-w-0">{children}</div>}
        {hasMentions && (
          <div
            data-curiosities
            className={clsx('@container mt-7 min-w-0 border-line', hasList && 'border-t pt-7 lg:ml-10 lg:border-l lg:border-t-0 lg:pl-10 lg:pt-0')}
          >
            {isLoading ? <RankingCuriositiesSkeleton /> : <Mentions lead={lead} others={others} isTall={hasList && others.length <= 3} />}
          </div>
        )}
      </div>
      {specialists.length > 0 && <Specialists curiosities={specialists} />}
    </>
  );
};

export default RankingColumns;
