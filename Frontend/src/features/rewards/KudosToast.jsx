import KudosBadge from '../../components/ui/KudosBadge.jsx';
import { joinRewardLabels } from './kudos.js';

// Contenido del toast de una acción que ha dado kudos. react-hot-toast lo pinta dentro de un `role="status"`, que lo anuncia.
const KudosToast = ({ message, amount, rewards }) => (
  <span className="flex flex-col gap-1.5">
    <span>{message}</span>
    <span className="flex items-center gap-2 font-semibold">
      <KudosBadge value={`+${amount}`} className="shrink-0" />
      <span className="min-w-0">{joinRewardLabels(rewards)}</span>
    </span>
  </span>
);

export default KudosToast;
