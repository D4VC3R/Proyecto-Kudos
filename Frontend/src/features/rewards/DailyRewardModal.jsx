import React, { useState, useEffect } from 'react';
import { AnimatePresence, animate } from 'motion/react';
import Modal from '../../components/ui/Modal.jsx';
import Button from '../../components/ui/Button.jsx';
import MotionScope from '../../components/ui/MotionScope.jsx';
import MysteryBox from './MysteryBox.jsx';
import RewardReveal from './RewardReveal.jsx';

const DailyRewardModal = ({ isOpen, onClose, data }) => {
  const [isRevealed, setIsRevealed] = useState(false);
  const [displayedKudos, setDisplayedKudos] = useState(0);
  const [isMultiplierActive, setIsMultiplierActive] = useState(false);

  useEffect(() => {
    if (isOpen) {
      setIsRevealed(false);
      setIsMultiplierActive(false);
    }
  }, [isOpen]);

  useEffect(() => {
    if (isRevealed && data) {
      if (data.isCritical) {
        setDisplayedKudos(data.baseKudos);

        const timer = setTimeout(() => {
          setIsMultiplierActive(true);
          animate(data.baseKudos, data.kudos, {
            duration: 1.5,
            ease: "circOut",
            onUpdate: (latest) => setDisplayedKudos(Math.round(latest))
          });
        }, 800);

        return () => clearTimeout(timer);
      } else {
        setDisplayedKudos(data.kudos);
      }
    }
  }, [isRevealed, data]);

  if (!data) return null;

  const handleClose = () => {
    setIsRevealed(false);
    onClose();
  };

  const modalFooter = isRevealed ? (
    <Button onClick={handleClose} variant="primary" isFullWidth autoFocus>
      ¡Recoger recompensa!
    </Button>
  ) : null;

  return (
    <Modal
      isOpen={isOpen}
      onClose={handleClose}
      title={isRevealed ? "¡Recompensa desbloqueada!" : "Recompensa diaria"}
      footer={modalFooter}
    >
      <div className="relative flex flex-col items-center justify-center min-h-64 sm:min-h-72 text-center px-2 py-4">

        <MotionScope>
          <AnimatePresence mode="wait">
            {!isRevealed ? (
              <MysteryBox key="mystery-box" onReveal={() => setIsRevealed(true)} />
            ) : (
              <RewardReveal
                key="reward-content"
                data={data}
                displayedKudos={displayedKudos}
                isMultiplierActive={isMultiplierActive}
              />
            )}
          </AnimatePresence>
        </MotionScope>

      </div>
    </Modal>
  );
};

export default DailyRewardModal;
