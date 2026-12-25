import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
import JustWatchCredit from '../items/JustWatchCredit.jsx';
import { getSettingsPath } from '../profile/profileTabs.js';
import { MY_PLATFORMS, UNRATED } from './exploreFilters.js';

const Toggle = ({ filter: { key, label }, active, onChange, ...props }) => (
  <Checkbox
    label={label}
    checked={key in active}
    onChange={(event) => onChange({ [key]: event.target.checked ? 1 : undefined })}
    {...props}
  />
);

// Los filtros de sí o no de quien tiene sesión. `platforms` es el estado de «En mis plataformas», o `null` donde no lo hay.
const ExploreToggles = ({ platforms, active, onChange }) => (
  <div className="flex flex-col gap-4 lg:flex-row lg:gap-10">
    <div className="flex flex-col gap-1">
      <Toggle filter={UNRATED} active={active} onChange={onChange} aria-describedby="unrated-description" />
      <p id="unrated-description" className="pl-6 text-caption text-ink-muted">{UNRATED.description}</p>
    </div>
    {platforms && (
      <div className="flex flex-col items-start gap-1">
        {platforms.canUse ? (
          <Toggle filter={MY_PLATFORMS} active={active} onChange={onChange} disabled={platforms.isLoading} />
        ) : (
          <Button as={Link} to={getSettingsPath('platforms')} variant="link" className="text-small">Elige tus plataformas</Button>
        )}
        <p className={platforms.canUse ? 'pl-6 text-caption text-ink-muted' : 'text-caption text-ink-muted'}>
          <JustWatchCredit />
        </p>
      </div>
    )}
  </div>
);

export default ExploreToggles;
