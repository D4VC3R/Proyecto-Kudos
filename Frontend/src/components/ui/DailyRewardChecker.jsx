import React, { lazy, Suspense } from 'react';
import  useDailyRewardCheck  from '../../hooks/users/useDailyRewardCheck.js';

// El modal anima con motion: se descarga solo cuando hay una recompensa que enseñar, no en la carga inicial.
const DailyRewardModal = lazy(() => import('./DailyRewardModal.jsx'));

const DailyRewardChecker = () => {
  const { rewardData, isRewardOpen, closeRewardModal } = useDailyRewardCheck();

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
