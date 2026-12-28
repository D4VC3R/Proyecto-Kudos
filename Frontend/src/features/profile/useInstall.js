import { flushSync } from 'react-dom';
import { useMediaQuery } from '../../hooks/useMediaQuery.js';
import { isAppleMobile } from '../../lib/device.js';
import { recoverFocus } from '../../lib/focus.js';
import { useInstallStore } from '../../store/useInstallStore.js';

/**
 * Cómo se puede instalar Kudos en este navegador.
 *
 * @returns {object} `state.method`: `prompt` si el navegador lo ofrece, `ios` si hay que hacerlo desde su menú, o `null`
 * si no se puede o ya está abierta como aplicación. `actions.install` abre la ventana de instalación del navegador.
 */
export const useInstall = () => {
  const promptEvent = useInstallStore((state) => state.promptEvent);
  const isInstalled = useMediaQuery('(display-mode: standalone)');

  let method = null;
  if (promptEvent) method = 'prompt';
  else if (!isInstalled && isAppleMobile(navigator)) method = 'ios';

  const install = async () => {
    promptEvent.prompt();
    await promptEvent.userChoice;
    // Cada aviso sirve para una sola vez. Si se cancela, el navegador puede mandar otro, que puede haber llegado ya.
    if (useInstallStore.getState().promptEvent === promptEvent) {
      flushSync(() => useInstallStore.setState({ promptEvent: null }));
    }
    recoverFocus(document.getElementById('contenido'));
  };

  return { state: { method }, actions: { install } };
};
