import clsx from 'clsx';
import { Link } from 'react-router-dom';
import { Loader2, Send, X } from 'lucide-react';
// Componentes
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import Comment from './Comment.jsx';
import Button from '../../components/ui/Button.jsx';
import Input from '../../components/ui/Input.jsx';
import Textarea from '../../components/ui/Textarea.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
// Hooks
import { useCommentThread } from './useCommentThread.js';

const CommentBox = ({ itemId, userVote, className = "" }) => {
  const { state, actions } = useCommentThread({ itemId, userVote });
  const { comments } = state;

  if (state.isLoading) {
    return <div className="flex justify-center p-4"><Loader2 className="animate-spin text-accent" /></div>;
  }

  return (
    <section ref={state.sectionRef} tabIndex={-1} aria-labelledby="item-comments" className={clsx('outline-hidden', className)}>
      <SectionHead
        id="item-comments"
        title={<>Comentarios <span className="tabular-nums">({comments?.length || 0})</span></>}
      />

      {state.blockedUser && (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-md border border-line bg-surface p-4">
          <p className="min-w-0 wrap-break-word text-small text-ink">Ya no ves los comentarios de {state.blockedUser.name}.</p>
          <Button variant="secondary" isLoading={state.isUnblocking} onClick={actions.unblock}>Desbloquear</Button>
        </div>
      )}

      {state.isAuthenticated ? (
        <form onSubmit={actions.submitComment} className="mb-2 mt-4 grid gap-2">
          <Textarea
            label="Escribe un comentario"
            registration={actions.register('content')}
            placeholder="Escribe un comentario..."
            rows={3}
            autoComplete="off"
          />
          <div className="flex flex-wrap items-center justify-between gap-2">
            {state.canReview ? (
              <Checkbox
                label={`Publicar como reseña (tu nota: ${userVote.rating} de 100)`}
                checked={state.isReview}
                onChange={(e) => actions.setIsReview(e.target.checked)}
              />
            ) : (
              <span />
            )}
            <Button type="submit" isLoading={state.isPosting} icon={Send}>Publicar</Button>
          </div>
        </form>
      ) : (
        <div className="mb-2 mt-4 flex flex-col items-start gap-3">
          <p className="text-small text-ink-muted">Con una cuenta puedes comentar y responder a los demás.</p>
          <Button as={Link} to="/login" state={state.loginLinkState} variant="primary" className="whitespace-nowrap">
            Entra para comentar
          </Button>
        </div>
      )}

      <ul>
        {comments?.map((comment) => (
          <li key={comment.id} className="border-t border-line py-4">
            <Comment
              itemId={itemId}
              comment={comment}
              onRequestHide={() => actions.requestHide(comment.id)}
              onRequestDelete={() => actions.setCommentToDelete(comment.id)}
              onBlocked={actions.setBlockedUser}
              onReply={() => actions.toggleReply(comment.id)}
            />
            {state.replyingTo === comment.id && (
              <form
                onSubmit={(e) => { e.preventDefault(); actions.submitReply(comment.id); }}
                className="ml-6 mt-3 flex gap-2 sm:ml-10"
              >
                <Input
                  hideLabel
                  label="Escribe una respuesta"
                  value={state.replyContent}
                  onChange={(e) => actions.setReplyContent(e.target.value)}
                  placeholder="Escribe una respuesta..."
                  maxLength={2000}
                  autoFocus
                  className="min-w-0 flex-1"
                  autoComplete="off"
                />
                <Button type="submit" isLoading={state.isPosting} icon={Send} className="w-11 px-0" aria-label="Enviar respuesta" />
                <Button type="button" onClick={actions.cancelReply} variant="ghost" icon={X} className="w-11 px-0" title="Cancelar" aria-label="Cancelar respuesta" />
              </form>
            )}
            {comment.replies?.length > 0 && (
              <div className="ml-6 mt-3 flex flex-col gap-3 border-l border-line pl-4">
                {comment.replies.map((reply) => (
                  <Comment
                    key={reply.id}
                    itemId={itemId}
                    comment={reply}
                    onRequestHide={() => actions.requestHide(reply.id)}
                    onRequestDelete={() => actions.setCommentToDelete(reply.id)}
                    onBlocked={actions.setBlockedUser}
                  />
                ))}
              </div>
            )}
          </li>
        ))}
      </ul>
      {comments?.length === 0 && (
        <p className="py-4 text-small text-ink-muted">Sé el primero en comentar.</p>
      )}

      <ConfirmModal
        isOpen={!!state.commentToHide}
        onClose={() => actions.setCommentToHide(null)}
        title="Ocultar comentario"
        confirmText="Ocultar"
        mutation={state.hideComment}
        variables={{ id: state.commentToHide, reason: state.hideReason }}
        describeContent={false}
      >
        <p className="mb-4 text-ink-muted">
          El comentario se ocultará públicamente pero se mantendrá en el sistema. Los administradores podrán restaurarlo.
        </p>
        <Input
          label="Razón (obligatoria)"
          placeholder="Motivo para ocultar..."
          value={state.hideReason}
          onChange={(e) => actions.setHideReason(e.target.value)}
          autoFocus
        />
      </ConfirmModal>

      <ConfirmModal
        isOpen={!!state.commentToDelete}
        onClose={() => actions.setCommentToDelete(null)}
        title="Eliminar comentario"
        confirmText="Eliminar"
        isDanger
        mutation={state.deleteComment}
        variables={state.commentToDelete}
      >
        <p className="mb-2 text-ink-muted">¿Estás seguro de que deseas eliminar este comentario permanentemente?</p>
        <p className="text-sm text-ink-muted italic">Esta acción no se puede deshacer.</p>
      </ConfirmModal>
    </section>
  );
};

export default CommentBox;
