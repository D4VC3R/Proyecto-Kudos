import Input from '../../../components/ui/Input.jsx';
import Checkbox from '../../../components/ui/Checkbox.jsx';
import Textarea from '../../../components/ui/Textarea.jsx';
import { LIST_TITLE_MAX_LENGTH } from '../../lists/lists.js';

const AdminListFormBody = ({ form, setForm }) => {
  return (
    <div className="flex flex-col gap-4">
      <Input
        label="Título"
        placeholder="Ej. Para ver en una tarde de lluvia"
        name="title"
        maxLength={LIST_TITLE_MAX_LENGTH}
        value={form.title}
        onChange={(e) => setForm({ ...form, title: e.target.value })}
      />
      <div className="mt-4">
        <Textarea
          label="Descripción"
          placeholder="Cuenta de qué va la lista"
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
        />
      </div>
      <Checkbox
        className="mt-4"
        label="Lista numerada (muestra el puesto)"
        checked={form.is_ranked}
        onChange={(e) => setForm({ ...form, is_ranked: e.target.checked })}
      />
    </div>
  );
};

export default AdminListFormBody;
