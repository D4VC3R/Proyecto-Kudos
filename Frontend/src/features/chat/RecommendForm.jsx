import React, { useRef, useState } from 'react';
import { Check, Send } from 'lucide-react';
import { useConnections } from '../connections/useConnectionQueries.js';
import { useCircleRatings } from '../items/useItemQueries.js';
import { MESSAGE_MAX_LENGTH } from './chat.js';
import Button from '../../components/ui/Button.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import Textarea from '../../components/ui/Textarea.jsx';

const OLD_PHRASE_NOTICE = 'Ya le había llegado antes de cambiar la frase.';

/**
 * A quién recomendar un título y con qué frase. Aparte del modal porque se monta cada vez que se abre: ni la frase ni a
 * quién se ha enviado pasan de una vez a otra.
 *
 * @param {object} props
 * @param {(message: object, options: object) => void} props.onSend El `mutate` de `useRecommendItem`.
 */
const RecommendForm = ({ itemId, onSend, isSending }) => {
  const [page, setPage] = useState(1);
  const { data: response, isPending, isError } = useConnections(page);
  // Solo trae las notas de quien las comparte con sus conexiones.
  const { data: circleRatings } = useCircleRatings(itemId);
  const [body, setBody] = useState('');
  const [sentTo, setSentTo] = useState([]);
  // Uno por persona: si se pierde la respuesta y se vuelve a enviar, no le llega dos veces.
  const clientIds = useRef({});

  if (isPending) return <p role="status" className="text-small text-ink-muted">Cargando tus conexiones...</p>;
  if (isError) return <p role="alert" className="text-small font-semibold text-danger">No se pudieron cargar tus conexiones.</p>;
  if (response.data.length === 0) return <p className="text-small text-ink-muted">Ya no tienes conexiones.</p>;

  const ratedBy = new Set(circleRatings?.connections.map(({ person }) => person.id));
  const sentToPerson = (id) => sentTo.find((person) => person.id === id);
  const lastSent = sentTo.at(-1);

  const handleSend = (person) => {
    if (isSending || sentToPerson(person.id)) return;
    const isRetry = person.id in clientIds.current;
    clientIds.current[person.id] ??= crypto.randomUUID();
    const phrase = body.trim();
    onSend(
      { partnerId: person.id, clientId: clientIds.current[person.id], body: phrase },
      {
        // Si un intento anterior sí llegó, la API devuelve ese mensaje, con la frase que tenía entonces.
        // En el primero no se compara: la API quita de los extremos caracteres invisibles que `trim()` deja.
        onSuccess: ({ data: message }) => setSentTo((current) => [
          ...current,
          { ...person, hasOldPhrase: isRetry && message.body !== phrase },
        ]),
      },
    );
  };

  return (
    <div className="flex flex-col gap-5">
      <Textarea
        label="Añade una frase (opcional)"
        rows={2}
        maxLength={MESSAGE_MAX_LENGTH}
        value={body}
        onChange={(event) => setBody(event.target.value)}
      />
      <ul aria-label="Tus conexiones" className="flex max-h-60 flex-col gap-2 overflow-y-auto py-px">
        {response.data.map((person) => {
          const sent = sentToPerson(person.id);
          const isSent = Boolean(sent);
          return (
            <li key={person.id} className="flex items-center justify-between gap-3 rounded-md border border-line px-4 py-2">
              <div className="min-w-0">
                <p className="truncate font-semibold text-ink">{person.name}</p>
                {ratedBy.has(person.id) && <p className="text-caption text-ink-muted">Ya lo ha valorado</p>}
                {sent?.hasOldPhrase && <p className="text-caption font-semibold text-warning">{OLD_PHRASE_NOTICE}</p>}
              </div>
              {/* Con `aria-disabled` y no `disabled`, conserva el foco al enviar. */}
              <Button
                onClick={() => handleSend(person)}
                variant="secondary"
                icon={isSent ? Check : Send}
                aria-disabled={isSending || isSent || undefined}
                aria-label={`${isSent ? 'Enviado' : 'Enviar'} a ${person.name}`}
                className="shrink-0"
              >
                {isSent ? 'Enviado' : 'Enviar'}
              </Button>
            </li>
          );
        })}
      </ul>
      <p role="status" className="sr-only">
        {lastSent && `Enviado a ${lastSent.name}${lastSent.hasOldPhrase ? `. ${OLD_PHRASE_NOTICE}` : ''}`}
      </p>
      <Pagination meta={response.meta} onPageChange={setPage} />
    </div>
  );
};

export default RecommendForm;
