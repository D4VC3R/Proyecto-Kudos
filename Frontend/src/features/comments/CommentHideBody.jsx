import React from 'react';
import InputField from '../../components/ui/InputField.jsx';

const CommentHideBody = ({ hideReason, setHideReason }) => (
  <div className="flex flex-col gap-4">
    <p className="text-ink-muted">
      El comentario se ocultará públicamente pero se mantendrá en el sistema. Los administradores podrán restaurarlo.
    </p>
    <InputField
      label="Razón (obligatoria)"
      placeholder="Motivo para ocultar..."
      value={hideReason}
      onChange={(e) => setHideReason(e.target.value)}
      autoFocus
    />
  </div>
);

export default CommentHideBody;