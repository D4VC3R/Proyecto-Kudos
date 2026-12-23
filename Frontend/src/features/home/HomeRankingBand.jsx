import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import RankingBand from '../ranking/RankingBand.jsx';
import UserRankingRow from '../ranking/UserRankingRow.jsx';

// Banda del ranking global de la portada: texto con la posición del usuario y podio. Sin ranking no pinta nada.
const HomeRankingBand = ({ ranking, isAuthenticated }) => {
  if (!ranking?.podium?.length) return null;
  const { podium, me, myKudos, kudosToNext } = ranking;
  // La caché del ranking se vacía al entrar y salir, pero la posición solo cuenta con sesión.
  const myRank = isAuthenticated ? ranking.myRank : null;

  return (
    <RankingBand
      id="home-ranking"
      kicker="Ranking"
      title="Quién suma más kudos"
      description={(
        <>
          Votar, entrar cada día y conseguir que acepten tus propuestas suma kudos.
          {myRank && ` Vas el #${myRank}`}
          {myRank && (kudosToNext ? `: te faltan ${kudosToNext} para el #${myRank - 1}.` : '.')}
        </>
      )}
      aside={(
        <div className="mt-4 flex flex-wrap items-center gap-3">
          {myRank && <KudosBadge value={myKudos} size="lg" />}
          <Button as={Link} to="/ranking" variant="link">Ver ranking completo</Button>
        </div>
      )}
    >
      <ol>
        {podium.map((user) => <UserRankingRow key={user.id} user={user} />)}
        {me && <UserRankingRow user={me} />}
      </ol>
    </RankingBand>
  );
};

export default HomeRankingBand;
