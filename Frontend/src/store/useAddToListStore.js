import { create } from 'zustand';

// Ítem para el que está abierto el modal "Añadir a una lista". Sin persistencia.
// El modal se monta una sola vez en App.jsx y se abre desde las tarjetas y las fichas.
// `pathname` es la página desde la que se abrió: al cambiar de página se cierra (ver useAddToListModal).
export const useAddToListStore = create((set) => ({
  item: null,
  pathname: null,
  openAddToList: (item) => set({ item, pathname: window.location.pathname }),
  closeAddToList: () => set({ item: null, pathname: null }),
}));
