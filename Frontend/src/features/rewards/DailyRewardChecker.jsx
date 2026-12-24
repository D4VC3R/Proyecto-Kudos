import { lazy, Suspense } from 'react';
import  useDailyRewardCheck  from './useDailyRewardCheck.js';
import { useAchievementToast } from './useAchievementToast.js';

// El modal anima con motion: se descarga solo cuando hay una recompensa que enseñar, no en la carga inicial.
const DailyRewardModal = lazy(() => import('./DailyRewardModal.jsx'));

const DailyRewardChecker = () => {
  const { rewardData, isRewardOpen, closeRewardModal } = useDailyRewardCheck();
  useAchievementToast({ isPaused: isRewardOpen });

  if (!rewardData) return null;

  return (
    <Suspense fallback={null}>
      <DailyRewardModal
        isOpen={isRewardOpen}
        onClose={closeRewardModal}
        data={rewardData}
      />
    </Suspense>
  );
};

export default DailyRewardChecker;
