import { useId } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import ProgressBar from '../../components/ui/ProgressBar.jsx';
import { formatCount } from '../../lib/formatters.js';

// Total, posición y lo que falta para el siguiente hito de valoraciones, si queda alguno.
const KudosSummary = ({ total, rank, nextMilestone }) => {
  const milestoneId = useId();

  return (
    <Card className="grid gap-6 p-6 md:grid-cols-2 md:items-center">
      <div>
        <p className="font-display text-h1 tabular-nums text-ink">
          {formatCount(total)} <span className="text-h2 text-ink-muted">kudos</span>
        </p>
        {rank !== undefined && (
          <p className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-body text-ink">
            {rank ? `#${rank} del ranking` : 'Sin posición en el ranking'}
            <Button as={Link} to="/ranking" variant="link">Ver el ranking</Button>
          </p>
        )}
      </div>

      {nextMilestone && (
        <div className="flex flex-col gap-2">
          <p id={milestoneId} className="flex items-center justify-between gap-2 font-semibold text-ink">
            Próximo hito: {formatCount(nextMilestone.goal)} valoraciones
            <KudosBadge value={`+${nextMilestone.kudos_amount}`} className="shrink-0" />
          </p>
          <ProgressBar aria-labelledby={milestoneId} value={nextMilestone.current} max={nextMilestone.goal} />
          <p className="text-small text-ink-muted">
            Llevas {formatCount(nextMilestone.current)} de {formatCount(nextMilestone.goal)}
          </p>
        </div>
      )}
    </Card>
  );
};

export default KudosSummary;
