import { m } from 'motion/react';
import { Gift, Sparkles } from 'lucide-react';
import { useReducedMotion } from '../../hooks/useReducedMotion.js';
import { FOCUS_RING } from '../../components/ui/styles.js';

const ENTRY = {
  hidden: { opacity: 0, scale: 0.8 },
  visible: { opacity: 1, scale: 1, transition: { type: 'spring', stiffness: 300, damping: 20 } },
  exit: { opacity: 0, scale: 0, rotate: -15, transition: { duration: 0.2, ease: 'easeIn' } },
};

const MysteryBox = ({ onReveal }) => {
  // El destello late sin fin y es decorativo: `MotionConfig` solo le quitaría la escala, así que con movimiento
  // reducido no se anima.
  const reduceMotion = useReducedMotion();

  return (
    <m.button
      type="button"
      variants={ENTRY}
      initial="hidden"
      animate="visible"
      exit="exit"
      className={`flex flex-col items-center rounded-lg p-2 group ${FOCUS_RING}`}
      onClick={onReveal}
    >
      <m.div
        animate={{ y: [0, -10, 0] }}
        transition={{ repeat: Infinity, duration: 2, ease: 'easeInOut' }}
        className="relative mb-4 rounded-full bg-kudos p-6 text-on-kudos shadow-raised transition-transform motion-safe:group-hover:scale-105 sm:p-8"
      >
        <Gift size={56} aria-hidden="true" />
        <m.div
          animate={reduceMotion ? undefined : { scale: [1, 1.2, 1], opacity: [0.5, 1, 0.5] }}
          transition={{ repeat: Infinity, duration: 1.5, ease: 'easeInOut' }}
          className="absolute -top-1 -right-1 text-ink"
        >
          <Sparkles size={24} aria-hidden="true" />
        </m.div>
      </m.div>

      <span className="font-display text-h2 text-ink">
        ¡Recoge tu <span className="text-accent">bonus</span> diario!
      </span>
      <span className="mt-2 text-small text-ink-muted motion-safe:animate-pulse">
        Toca para abrir
      </span>
    </m.button>
  );
};

export default MysteryBox;
