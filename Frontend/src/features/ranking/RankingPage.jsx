import { useState } from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import UserRankingTable from './UserRankingTable.jsx';
import UserRankingSkeleton from './UserRankingSkeleton.jsx';
import { useUserCuriosities, useUserRanking } from '../profile/useUserQueries';

const RankingPage = () => {
  const [page, setPage] = useState(1);
  const { data: rankingResponse, isLoading, isFetching } = useUserRanking(page);
  // Las barras se comparan con el primero, que solo viene en la primera página (ya en la caché al pasar a otra).
  const { data: firstPage } = useUserRanking(1);
  const { data: curiosities, isPending: isLoadingCuriosities } = useUserCuriosities();

  const topPage = rankingResponse?.data?.top_page ?? [];
  const meta = rankingResponse?.meta?.top_pagination;
  const myPosition = rankingResponse?.meta?.my_position ?? null;
  const myRow = rankingResponse?.data?.my_page_data?.find(({ id }) => id === myPosition?.user_id);

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader
        title="Ranking"
        highlight="global"
        subtitle={(
          <>
            Se sube ganando kudos: con tus notas, reseñas, listas, conexiones y propuestas, y entrando cada día.{' '}
            <Link
              to="/tus-kudos"
              className={`rounded-sm text-accent underline decoration-1 underline-offset-4 hover:decoration-2 ${FOCUS_RING}`}
            >
              Cómo ganar más
            </Link>
          </>
        )}
      />
      <div
        className={clsx('transition-opacity duration-300', isFetching && !isLoading && 'pointer-events-none opacity-60')}
        aria-busy={isFetching || undefined}
      >
        {isLoading ? (
          <UserRankingSkeleton />
        ) : (
          <UserRankingTable
            items={topPage}
            leaderKudos={firstPage?.data?.top_page?.[0]?.total_kudos}
            myPosition={myPosition}
            myAvatar={myRow?.avatar}
            meta={meta}
            curiosities={isLoadingCuriosities ? null : curiosities ?? []}
            onPageChange={setPage}
          />
        )}
      </div>
    </div>
  );
};

export default RankingPage;
