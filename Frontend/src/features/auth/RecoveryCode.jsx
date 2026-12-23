import React, {useEffect, useRef, useState} from 'react';
import toast from 'react-hot-toast';
import {Copy, Download} from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
import {downloadText} from '../../lib/download.js';

const fileContent = (username, code) => [
  'Código de recuperación de Kudos',
  '',
  `Nombre de usuario: ${username}`,
  `Código: ${code}`,
  '',
  `Si olvidas la contraseña, pon otra con él en ${window.location.origin}/forgot-password`,
  'No lo compartas con nadie.',
  '',
].join('\n');

/**
 * Muestra un código de recuperación recién creado, que la API no vuelve a dar. No se puede continuar sin marcar que se
 * ha guardado.
 *
 * @param {object} props
 * @param {string} props.code
 * @param {string} props.username Va en el archivo: sin él, el código no sirve.
 * @param {string} props.continueText
 * @param {() => void} props.onContinue
 */
const RecoveryCode = ({code, username, continueText, onContinue}) => {
  const [isSaved, setIsSaved] = useState(false);
  const regionRef = useRef(null);

  // Sustituye al formulario que tenía el foco: sin esto se iría a `<body>` y un lector de pantalla no lo anunciaría.
  useEffect(() => regionRef.current.focus(), []);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(code);
      toast.success('Código copiado.');
    } catch {
      toast.error('No se ha podido copiar. Selecciona el código y cópialo a mano.');
    }
  };

  return (
    <div
      ref={regionRef}
      tabIndex={-1}
      role="group"
      aria-label="Código de recuperación"
      className="flex w-full flex-col gap-4 focus:outline-hidden"
    >
      <p className="text-small text-ink">
        Si olvidas la contraseña, <strong>sin este código no podrás recuperar tu cuenta</strong>. Guárdalo ahora: no
        volveremos a mostrarlo.
      </p>
      <p translate="no" className="select-all rounded-sm border border-line-strong bg-canvas p-4 text-center font-mono text-body font-semibold text-ink">
        {code}
      </p>
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" icon={Copy} onClick={copy} className="flex-1">
          Copiar
        </Button>
        <Button
          variant="secondary"
          icon={Download}
          onClick={() => downloadText(fileContent(username, code), 'kudos-codigo-de-recuperacion.txt')}
          className="flex-1"
        >
          Descargar
        </Button>
      </div>
      <Checkbox label="Lo he guardado" checked={isSaved} onChange={(event) => setIsSaved(event.target.checked)} />
      <Button isFullWidth disabled={!isSaved} onClick={onContinue}>
        {continueText}
      </Button>
    </div>
  );
};

export default RecoveryCode;
