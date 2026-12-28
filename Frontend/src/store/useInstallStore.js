import { create } from 'zustand';

// Aviso con el que el navegador ofrece instalar Kudos (`beforeinstallprompt`, solo en Chromium), o `null` si no lo ofrece.
export const useInstallStore = create(() => ({ promptEvent: null }));

/** Guarda el aviso del navegador para el botón «Instalar Kudos» de «Ajustes». */
export const captureInstallPrompt = () => {
  window.addEventListener('beforeinstallprompt', (event) => {
    // Sin esto, Chrome en Android enseña su propia ventana de instalación.
    event.preventDefault();
    useInstallStore.setState({ promptEvent: event });
  });
  window.addEventListener('appinstalled', () => useInstallStore.setState({ promptEvent: null }));
};
