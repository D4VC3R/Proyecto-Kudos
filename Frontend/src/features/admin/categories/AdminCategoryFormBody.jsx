import React from 'react';
import Input from '../../../components/ui/Input.jsx';
import Textarea from '../../../components/ui/Textarea.jsx';

const AdminCategoryFormBody = ({ formData, setFormData }) => {
  return (
    <>
      <Input
        label="Nombre de la categoría"
        placeholder="Ej. Diseño..."
        name="name"
        value={formData.name}
        onChange={(e) => setFormData({ ...formData, name: e.target.value })}
      />
      <div className="mt-4">
        <Textarea
          label="Descripción"
          placeholder="No me seas rancio..."
          value={formData.description}
          onChange={(e) => setFormData({ ...formData, description: e.target.value })}
        />
      </div>
    </>
  );
};

export default AdminCategoryFormBody;