import ConfirmModal from '../../../components/ui/ConfirmModal.jsx';
import AdminUserBanBody from './AdminUserBanBody.jsx';

/**
 * @param {object} props
 * @param {object} props.userActions Resultado de `useAdminUserActions`.
 */
const AdminUserModals = ({ userActions }) => {
  const { ban, setBan, banUser, userToRevoke, setUserToRevoke, revokeSessions } = userActions;

  return (
    <>
      <ConfirmModal
        isOpen={!!ban}
        onClose={() => setBan(null)}
        title="Suspender usuario"
        confirmText="Suspender"
        isDanger
        mutation={banUser}
        variables={ban}
        describeContent={false}
      >
        <AdminUserBanBody ban={ban} setBan={setBan}/>
      </ConfirmModal>

      <ConfirmModal
        isOpen={!!userToRevoke}
        onClose={() => setUserToRevoke(null)}
        title="Revocar sesiones"
        confirmText="Revocar sesiones"
        mutation={revokeSessions}
        variables={userToRevoke?.id}
      >
        <p className="text-ink-muted">
          ¿Confirmas que deseas cerrar todas las sesiones del usuario <span className="font-bold">{userToRevoke?.name}</span>?
          Esta acción lo desconectará de todos sus dispositivos.
        </p>
      </ConfirmModal>
    </>
  );
};

export default AdminUserModals;
