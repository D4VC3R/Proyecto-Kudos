import Textarea from '../../../components/ui/Textarea.jsx';

// Cuerpo del modal para resolver un reporte: ocultar, eliminar o descartar.
const AdminReportResolveBody = ({ verb, resolution, setResolution }) => {
  const { report, action, note } = resolution;
  const isDismiss = action === 'dismiss';
  const isUser = report.reportable_type === 'user';

  return (
    <div className="flex flex-col gap-4">
      <p className="text-ink-muted">
        Estás a punto de <span className="font-bold">{verb}</span>
        {isDismiss ? ' el reporte' : isUser ? ' el contenido del perfil' : ' el contenido reportado'}
        {report.content?.excerpt && (
          <span className="font-bold text-ink"> «{report.content.excerpt}»</span>
        )}.
      </p>

      <div className="mt-2">
        <Textarea
          label={isDismiss ? 'Nota interna (opcional)' : 'Motivo para el autor (obligatorio)'}
          placeholder={isDismiss ? 'Por qué no se actúa sobre este reporte...' : 'Explica al autor por qué se retira el contenido...'}
          value={note}
          onChange={(e) => setResolution({ ...resolution, note: e.target.value })}
          maxLength={1000}
        />
      </div>

      {!isDismiss && (
        <div className="mt-2 rounded-md border border-line bg-canvas p-3 text-small text-ink">
          El autor recibirá una notificación con este motivo y el correo para reclamar. Se cerrarán también los demás reportes pendientes de este contenido.
          {isUser && ' Se borrarán la biografía, los enlaces, la ciudad y el avatar del perfil.'}
        </div>
      )}
    </div>
  );
};

export default AdminReportResolveBody;
