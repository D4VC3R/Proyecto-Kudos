import React from 'react';
import { SendHorizontal } from 'lucide-react';
import { useMediaQuery } from '../../hooks/useMediaQuery.js';
import { MESSAGE_MAX_LENGTH } from './chat.js';
import Button from '../../components/ui/Button.jsx';
import Textarea from '../../components/ui/Textarea.jsx';

// Desde aquí se ve cuánto queda.
const COUNTER_FROM = MESSAGE_MAX_LENGTH - 100;

/**
 * Campo para escribir. Con teclado físico, Intro envía y Mayús + Intro cambia de línea; en una pantalla táctil, Intro
 * cambia de línea y se envía con el botón.
 */
const MessageComposer = ({ name, draft, fieldRef, onChange, onSend }) => {
  const hasFinePointer = useMediaQuery('(pointer: fine)');

  const send = () => {
    onSend();
    // El foco sigue en el campo, y el teclado del móvil, abierto.
    fieldRef.current?.focus();
  };

  const handleKeyDown = (event) => {
    // Un Intro que confirma lo que propone un teclado de composición no envía. Safari lo marca solo con `keyCode` 229.
    const isComposing = event.nativeEvent.isComposing || event.keyCode === 229;
    if (event.key !== 'Enter' || event.shiftKey || !hasFinePointer || isComposing) return;
    event.preventDefault();
    send();
  };

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        send();
      }}
      className="flex items-end gap-2 border-t border-line p-3"
    >
      <Textarea
        ref={fieldRef}
        label={`Mensaje para ${name}`}
        hideLabel
        labelEnd={draft.length >= COUNTER_FROM && (
          <span className="text-caption tabular-nums text-ink-muted">{draft.length}/{MESSAGE_MAX_LENGTH}</span>
        )}
        rows={2}
        maxLength={MESSAGE_MAX_LENGTH}
        placeholder="Escribe un mensaje"
        value={draft}
        onChange={(event) => onChange(event.target.value)}
        onKeyDown={handleKeyDown}
        className="min-w-0 flex-1"
        inputClassName="field-sizing-content max-h-32 min-h-11 resize-none"
      />
      <Button type="submit" icon={SendHorizontal} aria-label="Enviar" className="w-11 px-0" />
    </form>
  );
};

export default MessageComposer;
