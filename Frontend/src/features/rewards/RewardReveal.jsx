import { m, AnimatePresence } from 'motion/react';
import { Trophy, Sparkles, Zap, Star } from 'lucide-react';

// La raíz encadena a sus hijos, que heredan `hidden` y `visible`.
const REVEAL = {
  hidden: { opacity: 0, scale: 0.5, y: 20 },
  visible: {
    opacity: 1,
    scale: 1,
    y: 0,
    transition: { type: 'spring', stiffness: 400, damping: 15, delayChildren: 0.1, staggerChildren: 0.15 },
  },
};
const POP_IN = {
  hidden: { opacity: 0, scale: 0.8 },
  visible: { opacity: 1, scale: 1, transition: { type: 'spring', stiffness: 300, damping: 20 } },
};
const FADE_UP = {
  hidden: { opacity: 0, y: 20 },
  visible: { opacity: 1, y: 0, transition: { duration: 0.4, ease: [0.22, 1, 0.36, 1] } },
};
const MULTIPLIER_POP = {
  hidden: { scale: 0, opacity: 0, y: 20 },
  visible: { scale: 1, opacity: 1, y: 0, transition: { type: 'spring', stiffness: 300, damping: 15 } },
  exit: { scale: 0, opacity: 0, y: 20, transition: { duration: 0.2, ease: 'easeIn' } },
};

// El dorado de los kudos solo se usa como fondo (con `on-kudos`) o como borde, nunca como color de texto.
const RewardReveal = ({ data, displayedKudos, isMultiplierActive }) => {
  const isUpgraded = data.isCritical && isMultiplierActive;
  const trophyStyles = isUpgraded ? 'bg-kudos text-on-kudos shadow-raised' : 'bg-kudos/25 text-ink';
  const amountStyles = isUpgraded ? 'bg-kudos text-on-kudos' : 'bg-kudos/25 text-ink';

  return (
    <m.div
      variants={REVEAL}
      initial="hidden"
      animate="visible"
      className="flex flex-col items-center w-full"
    >
      <m.div
        layout
        className={`flex items-center justify-center h-20 w-20 sm:h-24 sm:w-24 rounded-full mb-4 transition-colors duration-700 ${trophyStyles}`}
      >
        <Trophy size={48} strokeWidth={2} aria-hidden="true" />
      </m.div>

      <m.h2 variants={POP_IN} className="font-display text-h1 text-ink">
        ¡Día <span className="text-accent">{data.streak}</span>!
      </m.h2>

      <m.div variants={FADE_UP} className="mt-3 flex flex-col items-center">
        <p className="text-body text-ink-muted">Has ganado</p>
        <span className={`mt-2 inline-flex items-center gap-2 rounded-full px-5 py-2 font-display text-h1 tabular-nums transition-colors duration-700 ${amountStyles}`}>
          <Star size={28} fill="currentColor" aria-hidden="true" />
          +{displayedKudos}
        </span>
        <p className="mt-1 text-h3 text-ink">Kudos</p>
      </m.div>

      <AnimatePresence>
        {isUpgraded && (
          <m.div
            variants={MULTIPLIER_POP}
            initial="hidden"
            animate="visible"
            exit="exit"
            className="mt-4 flex items-center gap-2 rounded-full bg-kudos px-4 py-2 font-semibold text-on-kudos shadow-raised"
          >
            <Zap size={18} className="motion-safe:animate-pulse" fill="currentColor" aria-hidden="true" />
            <span className="text-small uppercase">¡Multiplicador x{data.multiplier}!</span>
          </m.div>
        )}
      </AnimatePresence>

      {data.isNewRecord && (
        <m.div variants={FADE_UP} className="mt-5 flex items-center gap-2 rounded-full border border-kudos bg-surface px-4 py-2 font-semibold text-ink">
          <Sparkles size={18} className="motion-safe:animate-pulse" aria-hidden="true" />
          <span className="text-small">¡Nuevo récord histórico!</span>
        </m.div>
      )}
    </m.div>
  );
};

export default RewardReveal;
