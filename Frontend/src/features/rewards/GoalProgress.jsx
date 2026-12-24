import { useId } from 'react';
import ProgressBar from '../../components/ui/ProgressBar.jsx';
import { formatCount } from '../../lib/formatters.js';

// Lo que se lleva de una meta: título, barra y cifras. `children` va en la línea del título.
const GoalProgress = ({ title, current, goal, children }) => {
  const titleId = useId();

  return (
    <div className="flex flex-col gap-2">
      <p id={titleId} className="flex items-center justify-between gap-2 font-semibold text-ink">
        {title}
        {children}
      </p>
      <ProgressBar aria-labelledby={titleId} value={current} max={goal} />
      <p className="text-small text-ink-muted">Llevas {formatCount(current)} de {formatCount(goal)}</p>
    </div>
  );
};

export default GoalProgress;
