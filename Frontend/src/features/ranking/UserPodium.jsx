import Avatar from '../../components/ui/Avatar.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import Podium from './Podium.jsx';

// Podio del ranking de usuarios, en la portada y en /ranking.
const UserPodium = ({ users }) => (
  <Podium
    entries={users.map(({ id, rank, name, username, avatar, total_kudos: kudos, isMe }) => ({
      id,
      rank,
      name,
      isMe,
      // La API solo manda `username` si el perfil se puede enlazar.
      to: username && `/u/${username}`,
      image: <Avatar src={avatar} className="bg-line" />,
      figure: <KudosBadge value={kudos} />,
    }))}
  />
);

export default UserPodium;
