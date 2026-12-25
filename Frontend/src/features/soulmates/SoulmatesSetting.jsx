import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { recoverFocus } from '../../lib/focus.js';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import DeactivateSoulmatesModal from './DeactivateSoulmatesModal.jsx';
import SoulmatesIntro from './SoulmatesIntro.jsx';
import SoulmatesNotice from './SoulmatesNotice.jsx';

/** Activar y desactivar «Almas gemelas» fuera de su página, con las mismas condiciones. */
const SoulmatesSetting = ({ profile }) => {
  const [isConfirmingDeactivation, setIsConfirmingDeactivation] = useState(false);
  const contentRef = useRef(null);
  const isEnabled = profile.soulmates_enabled;
  const wasEnabledRef = useRef(isEnabled);

  // El botón pulsado desaparece al activar y al desactivar.
  useEffect(() => {
    if (wasEnabledRef.current !== isEnabled) recoverFocus(contentRef.current);
    wasEnabledRef.current = isEnabled;
  }, [isEnabled]);

  return (
    <div ref={contentRef} tabIndex={-1} className="focus:outline-hidden">
      {isEnabled ? (
        <Card className="flex max-w-reading flex-col gap-6 p-6 md:p-8">
          <p className="text-ink">
            Está activado. En <Button as={Link} to="/almas-gemelas" variant="link">«Almas gemelas»</Button> tienes a las
            personas que más coinciden contigo.
          </p>
          <SoulmatesNotice titleAs="h3" />
          <div>
            <Button variant="secondary" onClick={() => setIsConfirmingDeactivation(true)}>Desactivar «Almas gemelas»</Button>
          </div>
        </Card>
      ) : (
        <SoulmatesIntro birthdate={profile.birthdate} titleAs="h3" />
      )}

      <DeactivateSoulmatesModal isOpen={isConfirmingDeactivation} onClose={() => setIsConfirmingDeactivation(false)} />
    </div>
  );
};

export default SoulmatesSetting;
