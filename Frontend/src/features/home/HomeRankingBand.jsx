import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import RankingBand from '../ranking/RankingBand.jsx';
import UserPodium from '../ranking/UserPodium.jsx';
import { missingKudosText } from '../ranking/ranking.js';

// Banda del ranking global de la portada: texto con la posición del usuario y podio. Sin ranking no pinta nada.
const HomeRankingBand = ({ ranking, isAuthenticated }) => {
  if (!ranking.podium.length) return null;
  // La caché del ranking se vacía al entrar y salir, pero la posición solo cuenta con sesión.
  const position = isAuthenticated ? ranking.position : null;
  const missing = position && missingKudosText(position);

  return (
    <RankingBand id="home-ranking" className="grid grid-cols-1 gap-6 md:grid-cols-band md:items-center md:gap-10">
      <div data-ticket-stub>
        <p className="text-caption font-semibold uppercase tracking-widest text-kicker">Ranking</p>
        <h2 id="home-ranking" className="font-display text-h2">Quién suma más kudos</h2>
        <p className="mt-2 max-w-md text-ink-muted">
          Votar, entrar cada día y conseguir que acepten tus propuestas suma kudos.
          {position && ` Vas el ${position.rank}${missing ? `: ${missing}` : ''}.`}
        </p>
        <div className="mt-4 flex flex-wrap items-center gap-3">
          {position && <KudosBadge value={position.total_kudos} size="lg" />}
          <Button as={Link} to="/ranking" variant="link">Ver ranking completo</Button>
        </div>
      </div>
      <UserPodium users={ranking.podium} />
    </RankingBand>
  );
};

export default HomeRankingBand;
