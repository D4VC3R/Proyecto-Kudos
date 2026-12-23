import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { UserPlus } from 'lucide-react';
import { recoverFocus } from '../../lib/focus.js';
// Componentes
import ConnectButton from '../connections/ConnectButton.jsx';
import SoulmatesIntro from '../soulmates/SoulmatesIntro.jsx';
import Button from '../../components/ui/Button.jsx';
// Hooks
import { useProfile } from '../profile/useUserQueries.js';

/**
 * «Conectar» con quien invita. Hace falta tener activado «Almas gemelas»: si no lo está, se ofrece activarlo aquí.
 *
 * @param {object} props
 * @param {string} props.code Código del enlace de comparación.
 * @param {string} props.inviterName
 * @param {'interested' | 'connected' | null} props.status
 */
const ComparisonConnection = ({ code, inviterName, status }) => {
  const { data: profile } = useProfile();
  const [isActivating, setIsActivating] = useState(false);
  const sectionRef = useRef(null);
  const previousViewRef = useRef(null);

  const getView = () => {
    if (!profile) return null;
    if (status === 'connected') return 'connected';
    if (profile.soulmates_enabled) return 'connect';
    return isActivating ? 'activate' : 'disabled';
  };
  const view = getView();

  // El botón pulsado desaparece al pasar de un paso a otro: el foco se queda en el bloque.
  useEffect(() => {
    if (previousViewRef.current) recoverFocus(sectionRef.current);
    previousViewRef.current = view;
  }, [view]);

  if (!view) return null;

  return (
    <section
      ref={sectionRef}
      tabIndex={-1}
      aria-label={`Conectar con ${inviterName}`}
      className="flex flex-wrap items-center gap-3 focus:outline-hidden"
    >
      {view === 'connected' && (
        <>
          <p className="text-ink">{inviterName} y tú habéis conectado.</p>
          <Button as={Link} to="/conexiones" variant="secondary">Ver conexiones</Button>
        </>
      )}
      {view === 'connect' && (
        <ConnectButton path={`/comparisons/${code}/connection`} name={inviterName} isInterested={status === 'interested'} />
      )}
      {view === 'disabled' && (
        <Button icon={UserPlus} aria-label={`Conectar: ${inviterName}`} onClick={() => setIsActivating(true)}>Conectar</Button>
      )}
      {view === 'activate' && (
        <>
          <p className="w-full text-ink">Para conectar con otras personas, activa antes «Almas gemelas».</p>
          <SoulmatesIntro birthdate={profile.birthdate} />
        </>
      )}
    </section>
  );
};

export default ComparisonConnection;
