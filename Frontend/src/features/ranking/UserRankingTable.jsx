import Pagination from '../../components/ui/Pagination.jsx';
import MyRankingPosition from './MyRankingPosition.jsx';
import RankingBand from './RankingBand.jsx';
import UserPodium from './UserPodium.jsx';
import UserRankingRow from './UserRankingRow.jsx';

const UserRankingTable = ({ items, leaderKudos, myPosition, myAvatar, meta, onPageChange }) => {
  const users = items.map((user) => ({ ...user, isMe: user.id === myPosition?.user_id }));
  const podium = users.filter(({ rank }) => rank <= 3);
  const rows = users.filter(({ rank }) => rank > 3);

  return (
    <>
      <RankingBand
        id="user-ranking"
        kicker="Usuarios"
        title="Quién suma más kudos"
        description="Ordenado por kudos; con empate, va antes quien tiene la cuenta más antigua."
        isTitleTop
      >
        <div className="@container">
          {users.length === 0 && <p className="text-ink-muted">Todavía no hay nadie en el ranking.</p>}
          {podium.length > 0 && <UserPodium users={podium} />}
          {rows.length > 0 && (
            <ol>
              {rows.map((user) => <UserRankingRow key={user.id} user={user} leaderKudos={leaderKudos} />)}
            </ol>
          )}
          <Pagination meta={meta} onPageChange={onPageChange} />
        </div>
      </RankingBand>
      {myPosition && !users.some(({ isMe }) => isMe) && <MyRankingPosition position={myPosition} avatar={myAvatar} />}
    </>
  );
};

export default UserRankingTable;
