import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import { formatCount } from '../../lib/formatters.js';
import GoalProgress from './GoalProgress.jsx';
import LevelProgress from './LevelProgress.jsx';

// Total, nivel, posición y lo que falta para el nivel y el hito de valoraciones siguientes, si queda alguno.
const KudosSummary = ({ total, level, nextLevel, rank, nextMilestone }) => (
  <Card className="grid gap-6 p-6 md:grid-cols-2 md:items-center">
    <div>
      <p className="font-display text-h1 tabular-nums text-ink">
        {formatCount(total)} <span className="text-h2 text-ink-muted">kudos</span>
      </p>
      {level && <p className="mt-2 font-semibold text-ink">Nivel {level.number} · {level.name}</p>}
      {rank !== undefined && (
        <p className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-body text-ink">
          {rank ? `#${rank} del ranking` : 'Sin posición en el ranking'}
          <Button as={Link} to="/ranking" variant="link">Ver el ranking</Button>
        </p>
      )}
    </div>

    <div className="flex flex-col gap-6 empty:hidden">
      <LevelProgress nextLevel={nextLevel} />
      {nextMilestone && (
        <GoalProgress
          title={`Próximo hito: ${formatCount(nextMilestone.goal)} valoraciones`}
          current={nextMilestone.current}
          goal={nextMilestone.goal}
        >
          <KudosBadge value={`+${nextMilestone.kudos_amount}`} className="shrink-0" />
        </GoalProgress>
      )}
    </div>
  </Card>
);

export default KudosSummary;
