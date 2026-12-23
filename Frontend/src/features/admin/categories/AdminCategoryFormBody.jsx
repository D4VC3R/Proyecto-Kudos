import Input from '../../../components/ui/Input.jsx';
import Textarea from '../../../components/ui/Textarea.jsx';

const AdminCategoryFormBody = ({ form, setForm }) => {
  return (
    <div className="flex flex-col gap-4">
      <Input
        label="Nombre de la categoría"
        placeholder="Ej. Diseño..."
        name="name"
        value={form.name}
        onChange={(e) => setForm({ ...form, name: e.target.value })}
      />
      <div className="mt-4">
        <Textarea
          label="Descripción"
          placeholder="No me seas rancio..."
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
        />
      </div>
    </div>
  );
};

export default AdminCategoryFormBody;
