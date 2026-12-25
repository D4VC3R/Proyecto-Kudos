import { Copy, Share2 } from 'lucide-react';
import { copyText } from '../../lib/clipboard.js';
import { shareLink } from '../../lib/shareLink.js';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import OwnerOnlyNote from './OwnerOnlyNote.jsx';
import { getArchetypeText } from './ownDna.js';

/** El arquetipo, que se comparte como texto con un enlace a la portada: el resto del ADN no sale de aquí. */
const ArchetypeCard = ({ archetype }) => {
  const text = getArchetypeText(archetype);
  const url = window.location.origin;

  const copy = () => copyText(`${text} ${url}`, 'Texto copiado.', 'No se ha podido copiar.');

  return (
    <Card as="section" aria-labelledby="dna-archetype" className="flex flex-col gap-4 p-6">
      <div className="flex flex-col gap-2">
        <p className="text-caption font-semibold uppercase tracking-widest text-ink-muted">Tu arquetipo</p>
        <h3 id="dna-archetype" className="font-display text-h2 text-stamp">{archetype.name}</h3>
        <p className="text-ink">{archetype.phrase}</p>
      </div>
      <div className="flex flex-wrap gap-2">
        {navigator.share && (
          <Button icon={Share2} onClick={() => shareLink({ title: 'Mi arquetipo en Kudos', text, url })}>Compartir arquetipo</Button>
        )}
        <Button variant="secondary" icon={Copy} onClick={copy}>Copiar texto</Button>
      </div>
      <OwnerOnlyNote>Solo lo ves tú, salvo que lo compartas.</OwnerOnlyNote>
    </Card>
  );
};

export default ArchetypeCard;
