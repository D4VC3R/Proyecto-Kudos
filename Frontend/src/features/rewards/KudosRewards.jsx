import { Check } from 'lucide-react';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageSection from '../../components/ui/PageSection.jsx';

// Lo gastado de una recompensa que se acaba. No dice «ganada»: también cuenta lo hecho antes de que existiera.
const RewardProgress = ({ progress: { current, goal } }) => {
  if (current >= goal) {
    return (
      <p className="flex items-center gap-1 text-small font-semibold text-success">
        <Check size={16} aria-hidden="true" />
        Hecho
      </p>
    );
  }
  if (goal === 1) return null;
  return <p className="text-small text-ink-muted">Llevas {current} de {goal}</p>;
};

const KudosRewards = ({ rewards, isError }) => (
  <PageSection id="kudos-rewards" title="Cómo ganar más">
    {isError ? (
      <LoadError titleAs="h3" title="No se han podido cargar las recompensas" />
    ) : (
      <ul className="divide-y divide-line">
        {rewards.map(({ reason, name, description, kudos_amount: min, max_kudos_amount: max, progress }) => (
          <li key={reason} className="flex items-center justify-between gap-4 py-3 first:pt-0">
            <div className="min-w-0">
              <p className="font-semibold text-ink">{name}</p>
              <p className="text-small text-ink-muted">{description}</p>
              {progress && <RewardProgress progress={progress} />}
            </div>
            <KudosBadge value={max ? `${min} a ${max}` : `+${min}`} className="shrink-0" />
          </li>
        ))}
      </ul>
    )}
  </PageSection>
);

export default KudosRewards;
