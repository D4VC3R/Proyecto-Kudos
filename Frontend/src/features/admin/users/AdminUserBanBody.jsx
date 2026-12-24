import Checkbox from '../../../components/ui/Checkbox.jsx';
import Input from '../../../components/ui/Input.jsx';

const AdminUserBanBody = ({ ban, setBan }) => {
  return (
    <div className="flex flex-col gap-4">
      <p className="text-ink-muted">
        ¿Bloquear el acceso a <span className="font-bold">{ban.user.name}</span>?
      </p>

      <Input
        label="Motivo"
        placeholder="¿Qué ha hecho el nota?"
        value={ban.reason}
        onChange={(e) => setBan({ ...ban, reason: e.target.value })}
      />

      <Checkbox
        className="mt-2"
        label="Suspensión permanente"
        checked={ban.is_permanent}
        onChange={(e) => setBan({ ...ban, is_permanent: e.target.checked })}
      />

      {!ban.is_permanent && (
        <Input
          label="Días de suspensión"
          type="number"
          min="1"
          placeholder="No te cortes..."
          value={ban.days || ''}
          onChange={(e) => setBan({ ...ban, days: e.target.value })}
        />
      )}
    </div>
  );
};

export default AdminUserBanBody;
