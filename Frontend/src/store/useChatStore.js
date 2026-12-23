import { create } from 'zustand';
import { unsentText } from '../features/chat/chat.js';
import { useSessionStore } from './useSessionStore.js';

const EMPTY = { drafts: {}, outbox: [] };

// Lo que se escribe y aún no está en la API: el borrador de cada conversación y los mensajes que se envían o han
// fallado (`{clientId, partnerId, body, status: 'sending' | 'sent' | 'failed', error}`). Sin persistencia: un mensaje
// privado no se guarda en el navegador.
export const useChatStore = create((set) => ({
  ...EMPTY,
  setDraft: (partnerId, body) => set((state) => ({ drafts: { ...state.drafts, [partnerId]: body } })),
  addToOutbox: (entry) => set((state) => ({ outbox: [...state.outbox, entry] })),
  updateOutbox: (clientId, changes) => set((state) => ({
    outbox: state.outbox.map((entry) => (entry.clientId === clientId ? { ...entry, ...changes } : entry)),
  })),
  removeFromOutbox: (clientIds) => set((state) => ({
    outbox: state.outbox.filter(({ clientId }) => !clientIds.includes(clientId)),
  })),
  // La otra persona ha borrado su cuenta: lo que no se envió pasa a la conversación que queda, y nada lleva ya su id.
  moveUnsent: (partnerId, conversationId) => set((state) => {
    const { [partnerId]: draft, ...drafts } = state.drafts;
    const text = unsentText(state.outbox.filter((entry) => entry.partnerId === partnerId), draft);
    return {
      drafts: text ? { ...drafts, [conversationId]: text } : drafts,
      outbox: state.outbox.filter((entry) => entry.partnerId !== partnerId),
    };
  }),
}));

useSessionStore.subscribe((state, previous) => {
  if (state.user?.id !== previous.user?.id) useChatStore.setState(EMPTY);
});
