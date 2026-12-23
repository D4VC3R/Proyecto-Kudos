import React, { useState } from 'react';
import toast from 'react-hot-toast';
import { Download, Share2 } from 'lucide-react';
import { downloadBlob } from '../../lib/download.js';
import { PORTRAIT, SHARE_IMAGE_FONTS, drawPortrait } from '../../lib/share/shareImage.js';
import Button from '../../components/ui/Button.jsx';

const createImage = async (content) => {
  const logo = new Image();
  logo.src = '/logo.svg';
  await Promise.all([logo.decode(), ...SHARE_IMAGE_FONTS.map((font) => document.fonts.load(font))]);

  const canvas = Object.assign(document.createElement('canvas'), PORTRAIT);
  drawPortrait(canvas.getContext('2d'), content, logo, window.location.host);
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('El navegador no ha podido crear la imagen.'))), 'image/png');
  });
};

const toFile = (blob, filename) => new File([blob], filename, { type: 'image/png' });

// Compartir enlaces no implica poder compartir archivos: hay que preguntarlo con uno.
const canShareImage = () => Boolean(navigator.canShare?.({ files: [toFile(new Blob(), 'kudos.png')] }));

/**
 * Descarga o comparte una imagen vertical, para las historias. Se dibuja en el navegador, al pulsar.
 *
 * @param {object} props
 * @param {import('../../lib/share/shareImageContent.js').ShareImageContent} props.content
 * @param {string} props.filename
 */
const ShareImageButtons = ({ content, filename }) => {
  const [pending, setPending] = useState(null);

  const run = async (action, deliver, errorMessage) => {
    setPending(action);
    try {
      await deliver(await createImage(content));
    } catch (error) {
      // Cerrar el menú del sistema sin compartir también rechaza la promesa.
      if (error.name !== 'AbortError') toast.error(errorMessage);
    } finally {
      setPending(null);
    }
  };

  const share = () => run(
    'share',
    (blob) => navigator.share({ files: [toFile(blob, filename)] }),
    'No se ha podido compartir. Descarga la imagen.',
  );

  const download = () => run(
    'download',
    (blob) => downloadBlob(blob, filename),
    'No se ha podido crear la imagen. Inténtalo de nuevo.',
  );

  return (
    <div className="flex flex-wrap gap-2">
      {canShareImage() && (
        <Button icon={Share2} isLoading={pending === 'share'} disabled={Boolean(pending)} onClick={share}>Compartir imagen</Button>
      )}
      <Button variant="secondary" icon={Download} isLoading={pending === 'download'} disabled={Boolean(pending)} onClick={download}>
        Descargar imagen
      </Button>
    </div>
  );
};

export default ShareImageButtons;
