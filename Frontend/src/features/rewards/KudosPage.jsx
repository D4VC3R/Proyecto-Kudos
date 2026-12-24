import FeedbackState from '../../components/ui/FeedbackState.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import KudosMovements from './KudosMovements.jsx';
import KudosRewards from './KudosRewards.jsx';
import KudosSummary from './KudosSummary.jsx';
import { useKudosPage } from './useKudosPage.js';

const KudosPage = () => {
  const { state, actions } = useKudosPage();

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader title="Tus kudos" subtitle="Cuántos tienes, de dónde han salido y cómo ganar más." />
      {state.isLoading ? (
        <FeedbackState isLoading description="Cargando..." />
      ) : (
        <>
          <KudosSummary
            total={state.total}
            level={state.level}
            nextLevel={state.nextLevel}
            rank={state.rank}
            nextMilestone={state.nextMilestone}
          />
          <div className="grid gap-8 lg:grid-cols-2 lg:items-start lg:gap-12">
            <KudosMovements
              days={state.days}
              meta={state.movementsMeta}
              isError={state.isMovementsError}
              isChangingPage={state.isChangingPage}
              onPageChange={actions.handlePageChange}
            />
            <KudosRewards rewards={state.rewards} isError={state.isRewardsError} />
          </div>
        </>
      )}
    </div>
  );
};

export default KudosPage;
