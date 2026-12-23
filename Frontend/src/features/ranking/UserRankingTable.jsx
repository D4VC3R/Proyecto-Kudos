import Pagination from '../../components/ui/Pagination.jsx';
import RankingBand from './RankingBand.jsx';
import UserRankingMyPositionCard from './UserRankingMyPositionCard.jsx';
import UserRankingRow from './UserRankingRow.jsx';

const UserRankingTable = ({ items = [], myPosition = null, meta, onPageChange }) => (
  <RankingBand
    id="user-ranking"
    kicker="Usuarios"
    title="Quién suma más kudos"
    description="Ordenado por kudos; con empate, va antes quien tiene la cuenta más antigua."
    aside={<UserRankingMyPositionCard position={myPosition} />}
    isTitleTop
  >
    <div>
      {items.length === 0 ? (
        <p className="text-ink-muted">Todavía no hay nadie en el ranking.</p>
      ) : (
        <ol>
          {items.map((user) => (
            <UserRankingRow key={user.id} user={{ ...user, isMe: user.id === myPosition?.user_id }} />
          ))}
        </ol>
      )}
      <Pagination meta={meta} onPageChange={onPageChange} />
    </div>
  </RankingBand>
);

export default UserRankingTable;
