import Pagination from '../../components/ui/Pagination.jsx';
import MyRankingPosition from './MyRankingPosition.jsx';
import RankingBand from './RankingBand.jsx';
import RankingColumns from './RankingColumns.jsx';
import UserPodium from './UserPodium.jsx';
import UserRankingRow from './UserRankingRow.jsx';

const UserRankingTable = ({ items, leaderKudos, myPosition, myAvatar, meta, curiosities, onPageChange }) => {
  const users = items.map((user) => ({ ...user, isMe: user.id === myPosition?.user_id }));
  const podium = users.filter(({ rank }) => rank <= 3);
  const rows = users.filter(({ rank }) => rank > 3);

  return (
    <>
      <RankingBand id="user-ranking">
        <h2 id="user-ranking" className="sr-only">Quién suma más kudos</h2>
        {users.length === 0 && <p className="text-ink-muted">Todavía no hay nadie en el ranking.</p>}
        {podium.length > 0 && <UserPodium users={podium} />}
        <RankingColumns curiosities={curiosities} hasList={rows.length > 0}>
          <ol>
            {rows.map((user) => <UserRankingRow key={user.id} user={user} leaderKudos={leaderKudos} />)}
          </ol>
          <Pagination meta={meta} onPageChange={onPageChange} />
        </RankingColumns>
      </RankingBand>
      {myPosition && !users.some(({ isMe }) => isMe) && <MyRankingPosition position={myPosition} avatar={myAvatar} />}
    </>
  );
};

export default UserRankingTable;
