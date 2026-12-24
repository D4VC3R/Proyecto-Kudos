import { Link } from 'react-router-dom';
import Button from '../../../components/ui/Button.jsx';
import Chip from '../../../components/ui/Chip.jsx';
import DataTable from '../../../components/ui/DataTable.jsx';
import { FOCUS_RING } from '../../../components/ui/styles.js';
import AdminStatusChip from '../AdminStatusChip.jsx';

const AdminUsersTable = ({ users, userActions }) => {
  const { toggleBan, isBanPending, setUserToRevoke, revokeSessions } = userActions;
  const columns = [
    {
      id: 'user',
      header: 'Usuario',
      cell: (user) => (
        <>
          <Link
            to={`/admin/users/${user.id}`}
            className={`rounded-sm font-semibold text-ink underline-offset-3 hover:underline ${FOCUS_RING}`}
          >
            {user.name}
          </Link>
          <p className="text-caption text-ink-muted">{user.email ?? 'Sin correo'}</p>
        </>
      ),
    },
    {
      id: 'role',
      header: 'Rol',
      cell: (user) => <Chip>{user.role === 'admin' ? 'ADMIN' : 'USUARIO'}</Chip>,
    },
    {
      id: 'status',
      header: 'Estado',
      cell: (user) => (
        <AdminStatusChip tone={user.is_banned ? 'danger' : 'success'}>
          {user.is_banned ? 'SUSPENDIDO' : 'ACTIVO'}
        </AdminStatusChip>
      ),
    },
    {
      id: 'actions',
      header: 'Acciones',
      align: 'end',
      cell: (user) => (
        <div className="flex justify-end gap-2">
          {user.is_banned ? (
            <Button variant="secondary" onClick={() => toggleBan(user)} disabled={isBanPending}>
              Levantar la suspensión
            </Button>
          ) : (
            <Button variant="ghost" className="text-danger" onClick={() => toggleBan(user)} disabled={isBanPending}>
              Suspender
            </Button>
          )}
          <Button variant="secondary" onClick={() => setUserToRevoke(user)} disabled={revokeSessions.isPending}>
            Revocar sesiones
          </Button>
        </div>
      ),
    },
  ];

  return <DataTable caption="Usuarios" columns={columns} rows={users}/>;
};

export default AdminUsersTable;
