import Textarea from '../../../components/ui/Textarea.jsx';

const AdminProposalReviewBody = ({ review, setReview }) => {
  const isAccepting = review.status === 'accepted';

  return (
    <div className="flex flex-col gap-4">
      <p className="text-ink-muted">
        Estás a punto de <span className="font-bold">{isAccepting ? 'Aceptar' : 'Rechazar'}</span> la propuesta
        <span className="font-bold text-ink"> {review.name}</span>.
      </p>

      <div className="mt-2">
        <Textarea
          label="Notas de revisión"
          placeholder="Escribe el motivo del rechazo o notas para el usuario..."
          value={review.admin_notes}
          onChange={(e) => setReview({ ...review, admin_notes: e.target.value })}
        />
      </div>

      {isAccepting && (
        <div className="mt-2 rounded-md border border-line bg-canvas p-3 text-small text-ink">
          Al aceptar la propuesta, se creará un ítem público en la categoría correspondiente y el creador recibirá Kudos.
        </div>
      )}
    </div>
  );
};

export default AdminProposalReviewBody;
