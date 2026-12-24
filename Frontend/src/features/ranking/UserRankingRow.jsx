import clsx from 'clsx';
import Avatar from '../../components/ui/Avatar.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import UserLink from '../../components/ui/UserLink.jsx';

// Fila del ranking de usuarios a partir del cuarto. La barra compara sus kudos con los del primero (`leaderKudos`): va
// bajo el nombre si no hay sitio al lado.
const UserRankingRow = ({ user, leaderKudos }) => (
  <li className={clsx(
    'flex items-center gap-2.5 border-t border-line py-2.5 first:border-t-0 @md:gap-3.5',
    user.isMe && '-mx-2.5 rounded-md bg-line/40 px-2.5',
  )}>
    <span aria-hidden="true" className="min-w-6 text-center font-display text-lg font-semibold tabular-nums">{user.rank}</span>
    <Avatar src={user.avatar} className="h-9 w-9 bg-line" />
    <div className="flex min-w-0 flex-1 flex-col gap-1.5 @md:flex-row @md:items-center @md:gap-4">
      <span className="flex min-w-0 items-baseline font-display text-small font-semibold leading-tight tracking-tight @md:flex-1 @md:text-body @md:leading-tight">
        <span className="sr-only">Puesto {user.rank}: </span>
        {/* Se recorta el nombre y no la fila, que cortaría el anillo de foco del enlace. */}
        <UserLink username={user.username} className="truncate">{user.name}</UserLink>
        {user.isMe && <span className="ml-1 shrink-0 font-sans text-caption text-ink-muted">(tú)</span>}
      </span>
      <span aria-hidden="true" className="h-1.5 overflow-hidden rounded-full bg-line @md:w-2/5">
        <span
          className="block h-full origin-left rounded-full bg-kudos motion-safe:animate-grow"
          style={{ width: `${leaderKudos ? (user.total_kudos / leaderKudos) * 100 : 0}%` }}
        />
      </span>
    </div>
    {/* Ancho fijo para cinco cifras: las barras de todas las filas miden lo mismo y se pueden comparar. */}
    <span className="flex min-w-18 justify-end"><KudosBadge value={user.total_kudos} /></span>
  </li>
);

export default UserRankingRow;
