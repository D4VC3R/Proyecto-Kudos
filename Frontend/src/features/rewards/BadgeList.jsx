import ProgressBar from '../../components/ui/ProgressBar.jsx';
import { formatCount, formatDate } from '../../lib/formatters.js';
import Medal from './Medal.jsx';

// Insignias de una persona. En el perfil propio están las ocho, con la fecha de las conseguidas y el progreso de las que
// faltan; en el público, solo las conseguidas y sin ninguno de los dos datos.
const BadgeList = ({ badges }) => (
  <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    {badges.map(({ key, name, description, earned_at: earnedAt, progress }) => (
      <li key={key} className="flex gap-3 rounded-md border border-line bg-surface p-4">
        <Medal name={key} isEarned={!progress} />
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <h3 className="font-display text-h3 text-ink">{name}</h3>
          <p className="text-small text-ink-muted">{description}</p>
          {earnedAt && <p className="mt-auto pt-1 text-caption font-semibold text-ink">Conseguida el {formatDate(earnedAt)}</p>}
          {progress && (
            <div className="mt-auto flex flex-col gap-1 pt-1">
              <ProgressBar aria-label={`Progreso de ${name}`} value={progress.current} max={progress.goal} />
              <p className="text-caption text-ink-muted">Llevas {formatCount(progress.current)} de {formatCount(progress.goal)}</p>
            </div>
          )}
        </div>
      </li>
    ))}
  </ul>
);

export default BadgeList;
