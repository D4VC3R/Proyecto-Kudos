import React from 'react';
import clsx from 'clsx';
import Chip from '../../../components/ui/Chip.jsx';
import { formatMessageTime } from '../../chat/chat.js';

const DELETED_USER = 'Usuario eliminado';

// La copia del mensaje reportado y de los que lo rodean: lo único de una conversación que ve la moderación.
const ReportedConversation = ({ messages, author, reporter }) => {
  const names = { author: author?.name ?? DELETED_USER, reporter: reporter?.name ?? DELETED_USER };

  return (
    <details className="mt-2 max-w-sm">
      <summary className="w-fit cursor-pointer rounded-sm text-small text-accent underline underline-offset-3 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2">
        Ver la conversación
      </summary>
      <ol className="mt-2 flex flex-col gap-2">
        {messages.map((message, index) => (
          <li
            key={index}
            className={clsx('rounded-md border p-2', message.is_reported ? 'border-danger bg-danger/10' : 'border-line')}
          >
            <div className="flex flex-wrap items-center gap-2 text-caption text-ink-muted">
              <span className="font-semibold text-ink">{names[message.sent_by]}</span>
              <time dateTime={message.sent_at}>{formatMessageTime(message.sent_at)}</time>
              {message.is_reported && <Chip>Reportado</Chip>}
            </div>
            {message.item_name && <p className="wrap-anywhere">Recomienda «{message.item_name}»</p>}
            <p className="whitespace-pre-wrap wrap-anywhere">{message.body}</p>
          </li>
        ))}
      </ol>
    </details>
  );
};

export default ReportedConversation;
