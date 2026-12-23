import React from 'react';
import clsx from 'clsx';
import RecommendedItem from './RecommendedItem.jsx';

/**
 * Un mensaje. Lo escrito va siempre como texto: ni HTML ni enlaces, para que nadie mande a otro a una web desde aquí.
 *
 * @param {object} props
 * @param {object | null} [props.item] El título que recomienda; `null` si su ficha ya no está visible.
 * @param {string} props.author Quién lo ha escrito, para los lectores de pantalla.
 * @param {React.ReactNode} props.children Lo que va debajo: la hora, el estado y las acciones.
 */
const Message = ({ body, item, author, isMine, children }) => (
  <li className={clsx('flex max-w-4/5 flex-col gap-1', isMine ? 'items-end self-end' : 'items-start self-start')}>
    <div
      className={clsx(
        'flex flex-col gap-2 whitespace-pre-wrap wrap-anywhere rounded-md border px-3 py-2 text-ink',
        isMine ? 'border-accent/30 bg-accent/10' : 'border-line bg-canvas',
      )}
    >
      <span className="sr-only">{author}: </span>
      {item !== undefined && <RecommendedItem item={item} canVote={!isMine} />}
      {body}
    </div>
    {children}
  </li>
);

export default Message;
