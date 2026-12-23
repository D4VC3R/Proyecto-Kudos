import React from 'react';
import { Link } from 'react-router-dom';
import { UserCircle } from 'lucide-react';
import clsx from 'clsx';
import { formatMessageTime, messageSummary } from './chat.js';
import { formatUnreadCount } from '../notifications/notifications.js';
import Button from '../../components/ui/Button.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';

/**
 * @param {object} props
 * @param {object[]} props.conversations Las de GET /conversations.
 * @param {string | undefined} props.activeId La conversación abierta, por el id que lleva su ruta.
 */
const ConversationList = ({ conversations, activeId, hasMore, isLoadingMore, onLoadMore }) => (
  <>
    <ul aria-label="Conversaciones" className="divide-y divide-line">
      {conversations.map(({ id, partner, last_message: lastMessage, unread_count: unreadCount }) => (
        <li key={id}>
          <Link
            // Quien borró su cuenta ya no tiene id.
            to={`/mensajes/${partner.id ?? id}`}
            aria-current={(partner.id ?? id) === activeId ? 'page' : undefined}
            className="flex items-center gap-3 px-4 py-3 hover:bg-line/60 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset aria-[current]:bg-line/50"
          >
            <span className="h-11 w-11 shrink-0 overflow-hidden rounded-full border border-line bg-canvas text-ink-muted">
              <StorageImage src={partner.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
            </span>
            <span className="min-w-0 flex-1">
              <span className="flex items-baseline justify-between gap-2">
                <span className="truncate text-small font-semibold text-ink">{partner.name}</span>
                <time dateTime={lastMessage.created_at} className="shrink-0 text-caption text-ink-muted">
                  {formatMessageTime(lastMessage.created_at)}
                </time>
              </span>
              <span className="flex items-center justify-between gap-2">
                <span className={clsx('truncate text-small', unreadCount > 0 ? 'font-semibold text-ink' : 'text-ink-muted')}>
                  {lastMessage.is_mine && 'Tú: '}{messageSummary(lastMessage)}
                </span>
                {unreadCount > 0 && (
                  <span className="h-5 min-w-5 shrink-0 rounded-full bg-accent px-1 text-center text-caption font-bold leading-5 text-on-accent">
                    {formatUnreadCount(unreadCount)}
                    <span className="sr-only"> sin leer</span>
                  </span>
                )}
              </span>
            </span>
          </Link>
        </li>
      ))}
    </ul>
    {hasMore && (
      <div className="flex justify-center p-4">
        <Button variant="secondary" aria-disabled={isLoadingMore} onClick={onLoadMore}>Ver más conversaciones</Button>
      </div>
    )}
  </>
);

export default ConversationList;
