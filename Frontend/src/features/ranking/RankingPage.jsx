import { useState } from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import UserRankingTable from './UserRankingTable.jsx';
import RankingSkeleton from './RankingSkeleton.jsx';
import { useUserRanking } from '../profile/useUserQueries';

const RankingPage = () => {
  const [page, setPage] = useState(1);
  const { data: rankingResponse, isLoading, isFetching } = useUserRanking(page);

  const topPage = rankingResponse?.data?.top_page ?? [];
  const meta = rankingResponse?.meta?.top_pagination;
  const myPosition = rankingResponse?.meta?.my_position ?? null;

  return (
    <div className="flex w-full flex-col gap-8">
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
          <RankingSkeleton withAvatar />
        ) : (
          <UserRankingTable items={topPage} myPosition={myPosition} meta={meta} onPageChange={setPage} />
        )}
      </div>
    </div>
  );
};

export default RankingPage;
