import { useSearchParams } from 'react-router-dom';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { useMinimalProfile, useProfile } from '../profile/useUserQueries.js';
import { groupByDay } from './kudos.js';
import { useKudosMovements, useKudosRewards } from './useKudosQueries.js';

/** Hook para la página «Tus kudos». */
export const useKudosPage = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const page = Math.max(1, Number.parseInt(searchParams.get('page'), 10) || 1);

  const total = useSessionStore((state) => state.user?.total_kudos ?? 0);
  const { data: minimalProfile } = useMinimalProfile();
  const profile = useProfile();
  const movements = useKudosMovements(page);
  const rewards = useKudosRewards();

  useDocumentMeta({ title: 'Tus kudos · Kudos', robots: 'noindex' });

  return {
    state: {
      total,
      level: profile.data?.level,
      nextLevel: profile.data?.next_level,
      rank: minimalProfile?.ranking_position,
      isLoading: movements.isPending || rewards.isPending || profile.isPending,
      days: groupByDay(movements.data?.data ?? []),
      movementsMeta: movements.data?.meta,
      isMovementsError: movements.isError,
      isChangingPage: movements.isPlaceholderData,
      rewards: rewards.data?.rewards ?? [],
      nextMilestone: rewards.data?.next_milestone ?? null,
      isRewardsError: rewards.isError,
    },
    actions: { handlePageChange: (next) => setSearchParams(next > 1 ? { page: next } : {}) },
  };
};
