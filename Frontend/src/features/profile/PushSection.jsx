import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import { recoverFocus } from '../../lib/focus.js';
import { useActivatePush, useDeactivatePush, usePushStatus } from '../notifications/usePush.js';
import { getSettingsPath } from './profileTabs.js';
import SettingSwitch from './SettingSwitch.jsx';

const PUSH_SETTINGS = [
  {
    setting: 'push_connections',
    label: 'Conexiones nuevas',
    description: 'Cuando conectas con alguien.',
  },
  {
    setting: 'push_messages',
    label: 'Mensajes',
    description: 'Cuando te escribe una de tus conexiones. El aviso dice quién es, no lo que pone.',
  },
  {
    setting: 'push_releases',
    label: 'Estrenos de tu wishlist',
    description: 'Cuando se estrena algo que tienes pendiente.',
  },
];

// Los casos en los que Kudos no puede activarlas y tiene que hacer algo la persona.
const BLOCKED = {
  denied: 'Has bloqueado las notificaciones de Kudos en este navegador. Para permitirlas, abre los ajustes del sitio con el icono que hay junto a la dirección o, si tienes Kudos instalado, los ajustes de notificaciones de tu dispositivo.',
  unsupported: 'Este navegador no admite notificaciones. Actualízalo o prueba con otro.',
  install: 'En el iPhone y el iPad, las notificaciones solo funcionan con Kudos instalado, desde iOS 16.4. Instálalo, ábrelo desde la pantalla de inicio y vuelve aquí para activarlas.',
};

// Sección «Notificaciones» de «Ajustes»: activarlas en este dispositivo y elegir de qué.
const PushSection = () => {
  const { data: status } = usePushStatus();
  const { mutate: activate, isPending: isActivating } = useActivatePush();
  const { mutate: deactivate, isPending: isDeactivating } = useDeactivatePush();
  const contentRef = useRef(null);
  const previousStatusRef = useRef(status);
  const isActive = status === 'active';

  // Al denegar el permiso desaparece el botón pulsado.
  useEffect(() => {
    if (previousStatusRef.current !== status) recoverFocus(contentRef.current);
    previousStatusRef.current = status;
  }, [status]);

  return (
    <div ref={contentRef} tabIndex={-1} className="focus:outline-hidden">
      <Card className="flex flex-col gap-4 p-6 md:p-8">
        <p className="text-small text-ink-muted">
          Te avisan en este dispositivo aunque Kudos esté cerrado. Al cerrar sesión se desactivan. Si la sesión
          caduca, suelen volver a activarse cuando entras con la misma cuenta, pero compruébalo aquí. Para que no
          caduque, marca «Recordarme» al entrar.
        </p>
        {BLOCKED[status] ? (
          <p className="text-small text-ink">
            {BLOCKED[status]}
            {status === 'install' && <> <Button as={Link} to={getSettingsPath('install')} variant="link">Cómo instalar Kudos</Button></>}
          </p>
        ) : (
          <div>
            <Button
              variant="secondary"
              onClick={() => (isActive ? deactivate() : activate())}
              isLoading={isActivating || isDeactivating}
            >
              {isActive ? 'Desactivar en este dispositivo' : 'Activar en este dispositivo'}
            </Button>
          </div>
        )}
        {isActive && (
          <fieldset>
            <legend className="font-semibold text-ink">De qué te avisamos en todos tus dispositivos</legend>
            <div className="divide-y divide-line">
              {PUSH_SETTINGS.map((props) => (
                <div key={props.setting} className="py-4 last:pb-0">
                  <SettingSwitch {...props} />
                </div>
              ))}
            </div>
          </fieldset>
        )}
      </Card>
    </div>
  );
};

export default PushSection;
