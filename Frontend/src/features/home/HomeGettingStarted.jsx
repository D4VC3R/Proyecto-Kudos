import { Link } from 'react-router-dom';
import { ChevronRight, Circle, CircleCheck } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import ProgressBar from '../../components/ui/ProgressBar.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { useGettingStarted } from './useGettingStarted.js';

const ROW = 'flex min-h-12 items-center gap-3 py-2';

const Point = ({ label, to, isDone }) => (
  <li>
    {isDone ? (
      <div className={`${ROW} text-ink-muted`}>
        <CircleCheck size={20} className="shrink-0 text-success" aria-hidden="true" />
        <span className="grow">{label}</span>
        <span className="text-small">Hecho</span>
      </div>
    ) : (
      <Link to={to} className={`${ROW} rounded-sm font-semibold text-ink hover:underline ${FOCUS_RING}`}>
        <Circle size={20} className="shrink-0 text-ink-muted" aria-hidden="true" />
        <span className="grow">{label}</span>
        <ChevronRight size={20} className="shrink-0 text-ink-muted" aria-hidden="true" />
      </Link>
    )}
  </li>
);

// Con sesión: lo que falta por hacer para sacarle partido a Kudos. Se va al completarla o al cerrarla.
const HomeGettingStarted = () => {
  const { points, dismiss, isDismissing } = useGettingStarted();
  if (!points.length) return null;

  const doneCount = points.filter(({ isDone }) => isDone).length;

  return (
    <PageSection
      id="home-getting-started"
      title="Completa tu Kudos"
      tools={<Button variant="link" onClick={dismiss} isLoading={isDismissing}>No volver a mostrar</Button>}
    >
      <Card className="px-4 py-3">
        <div className="flex items-center gap-3 pb-2">
          <ProgressBar value={doneCount} max={points.length} aria-label="Completado" />
          <span className="shrink-0 text-small text-ink-muted">{doneCount} de {points.length}</span>
        </div>
        <ul className="divide-y divide-line">
          {points.map((point) => <Point key={point.to} {...point} />)}
        </ul>
      </Card>
    </PageSection>
  );
};

export default HomeGettingStarted;
