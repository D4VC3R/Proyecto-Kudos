import Select from '../../../components/ui/Select.jsx';
import Textarea from '../../../components/ui/Textarea.jsx';

const AdminItemModerateBody = ({ moderation, setModeration }) => {
  const isDeactivating = moderation.status === 'inactive';

  return (
    <div className="flex flex-col gap-4">
      <p className="text-small text-ink-muted">
        Estás moderando <span className="font-bold text-ink">{moderation.name}</span>. Selecciona un nuevo estado.
      </p>
      <Select
        label="Nuevo estado"
        value={moderation.status}
        onChange={(e) => setModeration({ ...moderation, status: e.target.value })}
        options={[
          { value: 'active', label: 'Activo' },
          { value: 'inactive', label: 'Inactivo' },
        ]}
      />
      <div className="mt-2">
        <Textarea
          label={`Razón ${isDeactivating ? '(Obligatoria al desactivar)' : ''}`}
          placeholder="Motivo de la moderación para el historial..."
          value={moderation.reason}
          onChange={(e) => setModeration({ ...moderation, reason: e.target.value })}
          required={isDeactivating}
        />
      </div>
    </div>
  );
};

export default AdminItemModerateBody;
