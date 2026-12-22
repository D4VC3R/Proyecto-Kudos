import { create } from 'zustand';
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
}));

useSessionStore.subscribe((state, previous) => {
  if (state.user?.id !== previous.user?.id) useChatStore.setState(EMPTY);
});
