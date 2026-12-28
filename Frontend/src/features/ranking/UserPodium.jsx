import Avatar from '../../components/ui/Avatar.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import LevelName from './LevelName.jsx';
import Podium from './Podium.jsx';

// Podio del ranking de usuarios, en la portada y en /ranking.
const UserPodium = ({ users }) => (
  <Podium
    entries={users.map(({ id, rank, name, username, avatar, level, total_kudos: kudos, isMe }) => ({
      id,
      rank,
      name,
      isMe,
      // La API solo manda `username` si el perfil se puede enlazar.
      to: username && `/u/${username}`,
      image: <Avatar src={avatar} className="bg-line" />,
      // El margen y la separación son los justos para que el peldaño no pase de su alto mínimo.
      figure: (
        <span className="-mt-1 flex flex-col items-center gap-1.5 @md:-mt-2 @3xl:gap-2">
          <LevelName level={level} />
          <KudosBadge value={kudos} className="@3xl:px-3 @3xl:text-small" />
        </span>
      ),
    }))}
  />
);

export default UserPodium;
