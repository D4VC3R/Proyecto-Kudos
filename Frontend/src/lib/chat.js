// Mensajes privados. Las páginas de una conversación van de la más nueva a la más vieja, como las pide la API: la
// primera es la del final de la conversación.
export const MESSAGE_MAX_LENGTH = 1000;
export const MESSAGES_REFETCH_MS = 5 * 1000;

const EXCERPT_LENGTH = 40;
const MAX_ANNOUNCED = 3;

// «80 o más» es el umbral de la API (`affinity.matches.min_rating`).
const OPENING_PHRASES = [
  (title) => `Los dos le hemos dado 80 o más a «${title}». ¿Qué fue lo que más te gustó?`,
  (title) => `Veo que también te gustó «${title}». ¿Me recomiendas algo parecido?`,
  (title) => `¡Coincidimos en «${title}»! ¿Cómo diste con ello?`,
];

/** Frases para empezar a hablar: una por cada título en el que coinciden. */
export const openingPhrases = (titles) => OPENING_PHRASES
  .slice(0, titles.length)
  .map((phrase, index) => phrase(titles[index].name));

/** El borrador al elegir una frase: sustituye a otra frase, no a lo que se haya escrito, y cabe en un mensaje. */
export const draftWithPhrase = (draft, phrase, phrases) => (
  !draft || phrases.includes(draft) ? phrase : `${draft} ${phrase}`.slice(0, MESSAGE_MAX_LENGTH)
);

/** Lo que no se ha llegado a enviar de una conversación: los mensajes de `useChatStore` y el borrador. */
export const unsentText = (outbox, draft) => [
  ...outbox.filter(({ status }) => status !== 'sent').map(({ body }) => body),
  draft,
].filter(Boolean).join('\n\n');

/** Página de la API con la posición desde la que pedir la anterior, que no cambia si se borran sus mensajes. */
export const messagesPage = ({ data, meta }) => ({ data, meta, before: meta.has_more ? data[0].position : undefined });

/** Mensajes de todas las páginas, del más viejo al más nuevo. */
export const flattenMessages = (pages) => [...pages].reverse().flatMap((page) => page.data);

/** Posición del último mensaje; 0 si no hay ninguno, que es lo que espera `after`. */
export const lastPosition = (messages) => messages.at(-1)?.position ?? 0;

/** Añade al final los mensajes nuevos, sin repetir los que ya estaban. */
export const appendMessages = (data, messages) => {
  const [newest, ...older] = data.pages;
  const known = new Set(newest.data.map(({ id }) => id));
  const added = messages.filter(({ id }) => !known.has(id));
  if (added.length === 0) return data;
  return { ...data, pages: [{ ...newest, data: [...newest.data, ...added] }, ...older] };
};

export const removeMessage = (data, messageId) => ({
  ...data,
  pages: data.pages.map((page) => ({ ...page, data: page.data.filter(({ id }) => id !== messageId) })),
});

/** El voto propio en todos los mensajes que recomiendan un título. */
export const withItemVote = (data, itemId, vote) => ({
  ...data,
  pages: data.pages.map((page) => ({
    ...page,
    data: page.data.map((message) => (
      message.item?.id === itemId ? { ...message, item: { ...message.item, user_vote: vote } } : message
    )),
  })),
});

/** Un mensaje en una línea de texto. Una recomendación puede ir sin frase, y sin título si su ficha ya no está. */
export const messageSummary = ({ body, item }) => (
  [item && `Te recomiendo «${item.name}»`, body].filter(Boolean).join('. ') || 'Un título recomendado'
);

/** Principio de un mensaje, para distinguir su botón de los demás. */
export const messageExcerpt = (message) => {
  const text = messageSummary(message);
  return text.length > EXCERPT_LENGTH ? `${text.slice(0, EXCERPT_LENGTH).trimEnd()}…` : text;
};

/** Lo que se lee al llegar mensajes: su texto o, si son muchos de golpe, solo cuántos. */
export const announcement = (messages, name) => (
  messages.length > MAX_ANNOUNCED
    ? `${messages.length} mensajes nuevos de ${name}`
    : messages.map((message) => `${name}: ${messageSummary(message)}`).join('. ')
);

/** Por qué no se ha enviado un mensaje. Solo un 4xx trae un motivo que sirva a quien escribe. */
export const sendErrorText = (error) => (
  error.status >= 400 && error.status < 500
    ? error.message
    : 'No se ha podido enviar. Comprueba tu conexión e inténtalo de nuevo.'
);

/** Hora de un mensaje, con el día si no es de hoy. */
export const formatMessageTime = (dateString, now = new Date()) => {
  const date = new Date(dateString);
  const time = date.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
  if (date.toDateString() === now.toDateString()) return time;
  const day = date.toLocaleDateString('es-ES', {
    day: 'numeric',
    month: 'short',
    ...(date.getFullYear() !== now.getFullYear() && { year: 'numeric' }),
  });
  return `${day}, ${time}`;
};
