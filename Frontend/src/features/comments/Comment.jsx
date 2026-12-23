import React from 'react';
import { UserCircle, EyeOff, Eye, Trash2, Edit2, Check, X, Star, Reply } from 'lucide-react';
import { formatDate } from '../../lib/formatters';
// Componentes
import Button from '../../components/ui/Button.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import Chip from '../../components/ui/Chip.jsx';
import Textarea from '../../components/ui/Textarea.jsx';
import UserLink from '../../components/ui/UserLink.jsx';
import ReportMenu from '../moderation/ReportMenu.jsx';
// Hooks
import { useComment } from './useComment.js';

const Comment = ({ comment, itemId, onRequestHide, onRequestDelete, onReply, onBlocked, isReply = false }) => {
  const { state, actions } = useComment({ comment, itemId });
  const { isAdmin, isOwner, isAuthenticated, isEdited, isDeletedUser } = state;
  const author = comment.user;

  const ICON_BUTTON = 'min-h-9 w-9 px-0';

  return (
    <div className={`flex gap-3 ${comment.is_hidden ? 'opacity-60' : ''}`}>

      <div className="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-line text-ink-muted">
        <StorageImage src={author?.avatar || author?.profile?.avatar} alt={isDeletedUser ? 'Usuario eliminado' : (author?.name || 'Usuario')} className="w-full h-full object-cover" fallbackIcon={UserCircle} />
      </div>

      <div className="flex-1 min-w-0">
        <div className="flex flex-wrap justify-between items-start gap-2">

          <div className="flex flex-col min-w-0">
            <div className="flex items-center gap-2 flex-wrap">
              <UserLink username={author?.username} className="truncate text-small font-semibold text-ink">
                {isDeletedUser ? 'Usuario eliminado' : (author?.name || 'Usuario')}
              </UserLink>
              {comment.is_review && (
                <Chip className="shrink-0 gap-1">
                  <Star size={12} aria-hidden="true" className="fill-kudos text-kudos" />
                  <span>Reseña{comment.rating != null && <> · {comment.rating}<span className="sr-only"> de 100</span></>}</span>
                </Chip>
              )}
              {isEdited && <span className="shrink-0 text-caption italic text-ink-muted">(editado)</span>}
            </div>
            <span className="text-caption text-ink-muted">{formatDate(comment.created_at)}</span>
          </div>

          <div className="flex items-center gap-1 shrink-0">
            {isOwner && !comment.is_hidden && (
              <Button onClick={actions.startEditing} variant="ghost" className={ICON_BUTTON} title="Editar" aria-label="Editar" icon={Edit2} />
            )}
            {isAdmin && !comment.is_hidden && (
              <Button onClick={onRequestHide} variant="ghost" className={`${ICON_BUTTON} text-warning`} title="Ocultar (Moderación)" aria-label="Ocultar (Moderación)" icon={EyeOff} />
            )}
            {isAdmin && comment.is_hidden && (
              <Button onClick={actions.unhide} disabled={state.isUnhiding} variant="ghost" className={`${ICON_BUTTON} text-success`} title="Restaurar" aria-label="Restaurar" icon={Eye} />
            )}
            {isAdmin && (
              <Button onClick={onRequestDelete} variant="ghost" className={`${ICON_BUTTON} text-danger`} title="Eliminar" aria-label="Eliminar" icon={Trash2} />
            )}
            {onReply && isAuthenticated && !comment.is_hidden && !isDeletedUser && (
              <Button onClick={onReply} variant="ghost" className={ICON_BUTTON} title="Responder" aria-label="Responder" icon={Reply} />
            )}
            {isAuthenticated && !isOwner && !isAdmin && !comment.is_hidden && !isDeletedUser && (
              <ReportMenu type="comment" id={comment.id} label="comentario" user={author} onBlocked={onBlocked} />
            )}
          </div>
        </div>

        {comment.is_hidden && (!isAdmin && !isOwner) ? (
          <div className="mt-1 text-small italic text-warning">
            [Comentario oculto por moderación: {comment.hidden_reason || 'Sin motivo especificado'}]
          </div>
        ) : state.isEditing ? (
          <div className="mt-2 flex flex-col gap-2">
            <Textarea
              hideLabel
              label="Editar comentario"
              value={state.editContent}
              onChange={(e) => actions.setEditContent(e.target.value)}
              rows={3}
              disabled={state.isUpdating}
            />
            <div className="flex gap-2 justify-end">
              <Button onClick={actions.cancelEditing} disabled={state.isUpdating} variant="ghost" className={ICON_BUTTON} icon={X} aria-label="Cancelar edición" />
              <Button onClick={actions.saveEdit} disabled={state.isUpdating || !state.editContent.trim()} variant="ghost" className={ICON_BUTTON} icon={Check} aria-label="Guardar cambios" />
            </div>
          </div>
        ) : (
          <>
            <p className="mt-1 max-w-prose wrap-break-word text-small leading-relaxed text-ink">{comment.content}</p>
            {comment.is_hidden && (
              <div className="mt-2 text-caption italic text-warning">
                [Oculto: {comment.hidden_reason || 'Sin motivo'}]
              </div>
            )}
          </>
        )}
      </div>
    </div>
  );
};

export default Comment;