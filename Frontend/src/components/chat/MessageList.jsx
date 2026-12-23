import React, { useEffect, useRef } from 'react';
import { Flag, ShieldAlert, Trash2 } from 'lucide-react';
import { useMessageScroll } from '../../hooks/chat/useMessageScroll.js';
import { formatMessageTime, messageExcerpt } from '../../lib/chat.js';
import Button from '../ui/Button.jsx';
import Message from './Message.jsx';

const ICON_ACTION = 'min-h-8 w-8 px-0 text-ink-muted hover:text-ink';

/**
 * Mensajes de una conversación, con su propio scroll.
 *
 * @param {object} props
 * @param {object} props.state El de `useConversation`.
 * @param {object} props.actions Las de `useConversation`.
 * @param {boolean} props.canReport
 * @param {React.RefObject<HTMLElement>} props.listRef Recibe la zona con scroll, que recoge el foco de los botones que
 * desaparecen.
 */
const MessageList = ({ state, actions, canReport, listRef, onReport, onDelete, onPhrasePick }) => {
  const { hasNewBelow, handleScroll, scrollToEnd, refs } = useMessageScroll({
    listRef,
    firstPosition: state.firstPosition,
    lastReceivedPosition: state.lastReceivedPosition,
    pendingCount: state.pending.length,
  });
  const focusList = () => listRef.current.focus({ preventScroll: true });

  // Al llegar al principio de la conversación desaparece el botón que pide los anteriores.
  const hadOlderRef = useRef(false);
  useEffect(() => {
    if (hadOlderRef.current && !state.hasOlder && document.activeElement === document.body) {
      listRef.current.focus({ preventScroll: true });
    }
    hadOlderRef.current = state.hasOlder;
  }, [state.hasOlder, listRef]);

  return (
    <div className="relative min-h-0 flex-1">
      <div
        ref={listRef}
        role="group"
        aria-label="Mensajes"
        tabIndex={0}
        onScroll={handleScroll}
        // El scroll lo coloca `useMessageScroll`: con el anclaje del navegador se movería dos veces.
        style={{ overflowAnchor: 'none' }}
        className="h-full overflow-y-auto overscroll-contain focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset"
      >
        <div ref={refs.contentRef} className="flex flex-col gap-4 p-4">
          {state.hasOlder && (
            <Button
              variant="secondary"
              className="self-center"
              aria-disabled={state.isLoadingOlder}
              onClick={actions.loadOlder}
            >
              Ver mensajes anteriores
            </Button>
          )}

          {state.isFirstTime && (
            <div className="flex items-start gap-3 rounded-md border border-line bg-canvas p-4 text-small text-ink">
              <ShieldAlert size={18} className="mt-0.5 shrink-0 text-accent" aria-hidden="true" />
              <p>
                No compartas datos personales, como tu dirección, tu teléfono o tus contraseñas. Si un mensaje te
                incomoda, repórtalo con el botón de la bandera que tiene debajo.
              </p>
            </div>
          )}

          {state.phrases.length > 0 && (
            <div className="flex flex-col gap-2">
              <h3 className="text-small font-semibold text-ink">¿No sabes cómo empezar?</h3>
              <ul className="flex flex-col items-start gap-2">
                {state.phrases.map((phrase) => (
                  <li key={phrase}>
                    <Button variant="secondary" className="py-2 text-left font-normal" onClick={() => onPhrasePick(phrase)}>
                      {phrase}
                    </Button>
                  </li>
                ))}
              </ul>
            </div>
          )}

          {!state.isEmpty && (
            <ol className="flex flex-col gap-3">
              {state.messages.map((message) => (
                <Message
                  key={message.id}
                  body={message.body}
                  item={message.item}
                  author={message.is_mine ? 'Tú' : state.partner.name}
                  isMine={message.is_mine}
                >
                  <div className="flex items-center gap-1 text-caption text-ink-muted">
                    <time dateTime={message.created_at}>{formatMessageTime(message.created_at)}</time>
                    {message.is_mine && !state.isReadOnly && (
                      <Button
                        variant="ghost"
                        icon={Trash2}
                        className={ICON_ACTION}
                        aria-label={`Eliminar mensaje: ${messageExcerpt(message)}`}
                        onClick={() => onDelete(message)}
                      />
                    )}
                    {!message.is_mine && canReport && (
                      <Button
                        variant="ghost"
                        icon={Flag}
                        className={ICON_ACTION}
                        aria-label={`Reportar mensaje: ${messageExcerpt(message)}`}
                        onClick={() => onReport(message)}
                      />
                    )}
                  </div>
                </Message>
              ))}
              {state.pending.map((entry) => (
                <Message key={entry.clientId} body={entry.body} author="Tú" isMine>
                  {entry.status === 'failed' ? (
                    <>
                      <p role="alert" className="text-right text-caption font-semibold text-danger">{entry.error}</p>
                      <div className="flex gap-2">
                        <Button
                          variant="ghost"
                          aria-label={`Descartar mensaje: ${messageExcerpt(entry)}`}
                          onClick={() => {
                            actions.discard(entry);
                            focusList();
                          }}
                        >
                          Descartar
                        </Button>
                        <Button
                          variant="secondary"
                          aria-label={`Reintentar el envío: ${messageExcerpt(entry)}`}
                          onClick={() => {
                            actions.retry(entry);
                            focusList();
                          }}
                        >
                          Reintentar
                        </Button>
                      </div>
                    </>
                  ) : (
                    <p className="text-caption text-ink-muted">{entry.status === 'sent' ? 'Enviado' : 'Enviando…'}</p>
                  )}
                </Message>
              ))}
            </ol>
          )}
        </div>
      </div>

      {hasNewBelow && (
        <Button onClick={scrollToEnd} className="absolute bottom-3 left-1/2 -translate-x-1/2 shadow-raised">
          Mensajes nuevos
        </Button>
      )}
    </div>
  );
};

export default MessageList;
