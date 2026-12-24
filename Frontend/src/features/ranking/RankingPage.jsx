import { useState } from 'react';
import clsx from 'clsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import UserRankingTable from './UserRankingTable.jsx';
import UserRankingSkeleton from './UserRankingSkeleton.jsx';
import { useUserRanking } from '../profile/useUserQueries';

const RankingPage = () => {
  const [page, setPage] = useState(1);
  const { data: rankingResponse, isLoading, isFetching } = useUserRanking(page);
  // Las barras se comparan con el primero, que solo viene en la primera página (ya en la caché al pasar a otra).
  const { data: firstPage } = useUserRanking(1);

  const topPage = rankingResponse?.data?.top_page ?? [];
  const meta = rankingResponse?.meta?.top_pagination;
  const myPosition = rankingResponse?.meta?.my_position ?? null;
  const myRow = rankingResponse?.data?.my_page_data?.find(({ id }) => id === myPosition?.user_id);

  return (
    <div className="flex w-full flex-col gap-8">
      <PageHeader
        title="Ranking"
        highlight="global"
        subtitle="Conéctate todos los días, mándanos propuestas y vota en tus categorías favoritas para subir en el ranking."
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
            onPageChange={setPage}
          />
        )}
      </div>
    </div>
  );
};

export default RankingPage;
