import React, { useEffect, useRef, useState } from 'react';
import toast from 'react-hot-toast';
import { Copy, Link2, Link2Off, Share2 } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import Modal from '../../components/ui/Modal.jsx';
import ModalButtons from '../../components/ui/ModalButtons.jsx';
// Hooks
import { useCreateComparisonLink, useRevokeComparisonLink } from './useComparisonMutations.js';
import { buildComparisonPath } from './comparison.js';

const LinkActions = ({ url, onRevoke }) => {
  const share = async () => {
    try {
      await navigator.share({ title: 'Compara tus gustos', text: '¿Cuánto coinciden nuestros gustos?', url });
    } catch (error) {
      // Cerrar el menú del sistema sin compartir también rechaza la promesa.
      if (error.name !== 'AbortError') toast.error('No se ha podido compartir. Copia el enlace.');
    }
  };

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      toast.success('Enlace copiado.');
    } catch {
      toast.error('No se ha podido copiar. Selecciona el enlace y cópialo a mano.');
    }
  };

  return (
    <>
      <p translate="no" className="select-all break-all rounded-sm border border-line-strong bg-canvas p-4 font-mono text-small text-ink">
        {url}
      </p>
      <div className="flex flex-wrap gap-2">
        {navigator.share && <Button icon={Share2} onClick={share}>Compartir</Button>}
        <Button variant="secondary" icon={Copy} onClick={copy}>Copiar</Button>
        <Button variant="ghost" icon={Link2Off} className="text-danger" onClick={onRevoke}>Anular</Button>
      </div>
    </>
  );
};

/**
 * Crea, comparte y anula el enlace para comparar gustos.
 *
 * @param {object} props
 * @param {string | null} props.code Código del enlace vigente.
 */
const ComparisonLinkCard = ({ code }) => {
  const [isRevoking, setIsRevoking] = useState(false);
  const headingRef = useRef(null);
  const lastCodeRef = useRef(code);
  const { mutate: createLink, isPending: isCreating } = useCreateComparisonLink();
  const { mutate: revokeLink, isPending: isRevokePending } = useRevokeComparisonLink();

  // Al crear o anular el enlace desaparece el botón pulsado: el foco pasa al título de la tarjeta.
  useEffect(() => {
    if (lastCodeRef.current === code) return;
    lastCodeRef.current = code;
    setIsRevoking(false);
    headingRef.current.focus();
  }, [code]);

  return (
    <Card className="flex flex-col gap-4 p-6 md:p-8">
      <h2 ref={headingRef} tabIndex={-1} className="font-display text-h3 text-ink focus:outline-hidden">Compara tus gustos</h2>
      <p className="text-small text-ink-muted">
        Cualquiera que abra este enlace verá tu nombre de usuario, tu avatar y cuántos títulos has valorado. Con su
        cuenta, verá también vuestra afinidad, las notas de los títulos en los que coincidís o discrepáis y, si os faltan
        títulos en común, algunos de los que has valorado, sin tus notas. Puedes anularlo cuando quieras.
      </p>
      {code ? (
        <LinkActions url={`${window.location.origin}${buildComparisonPath(code)}`} onRevoke={() => setIsRevoking(true)} />
      ) : (
        <div>
          <Button icon={Link2} isLoading={isCreating} onClick={() => createLink()}>Crear enlace</Button>
        </div>
      )}

      <Modal
        isOpen={isRevoking && Boolean(code)}
        onClose={() => setIsRevoking(false)}
        title="Anular el enlace"
        isBusy={isRevokePending}
        describeContent
        footer={
          <ModalButtons
            onClose={() => setIsRevoking(false)}
            onConfirm={() => revokeLink()}
            isPending={isRevokePending}
            confirmText="Anular enlace"
            actionStyle="danger"
          />
        }
      >
        <p className="text-ink">Quien lo tenga ya no podrá compararse contigo. Si creas otro, será distinto.</p>
      </Modal>
    </Card>
  );
};

export default ComparisonLinkCard;
