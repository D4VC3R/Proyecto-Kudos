import { Link } from 'react-router-dom';
import { Compass, Dna, FileUp } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import ShareImageButtons from '../share/ShareImageButtons.jsx';
import ArchetypeCard from './ArchetypeCard.jsx';
import CulturalDnaCard from './CulturalDnaCard.jsx';
import DnaSection, { RatedGroups, RatedItem } from './DnaSection.jsx';
import OwnerOnlyNote from './OwnerOnlyNote.jsx';
// Hooks
import { formatTitles } from '../../lib/text.js';
import { buildDnaContent } from '../../lib/share/shareImageContent.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { POPULARITY_TITLES } from './ownDna.js';

// Lo que el perfil público no enseña nunca. Los apartados sin datos suficientes no se pintan.
const PrivateDna = ({ least_liked_genres: leastLiked, popularity, hidden_gem: hiddenGem }) => {
  if (leastLiked.length === 0 && !popularity && !hiddenGem) return null;

  return (
    <>
      <SectionHead title="Solo para ti" />
      <OwnerOnlyNote>Esto no sale en tu perfil público, aunque enseñes tu ADN.</OwnerOnlyNote>
      <Card className="grid gap-8 p-6 md:grid-cols-2">
        {leastLiked.length > 0 && (
          <DnaSection title="Géneros que menos te gustan">
            <RatedGroups groups={leastLiked} />
          </DnaSection>
        )}

        {popularity && (
          <DnaSection title={POPULARITY_TITLES[popularity.verdict]}>
            <p className="text-small text-ink-muted">
              El {popularity.niche_percentage} % de lo que valoras está en la mitad menos popular de su categoría. Sale
              de {formatTitles(popularity.titles)}.
            </p>
          </DnaSection>
        )}

        {hiddenGem && (
          <DnaSection title="Tu joya oculta" className="md:col-span-2">
            <p className="text-small text-ink-muted">Poca gente lo conoce y a ti te encanta.</p>
            <RatedItem {...hiddenGem} />
          </DnaSection>
        )}
      </Card>
    </>
  );
};

/** Vista general de «Mi ADN». */
const GeneralDna = ({ dna }) => {
  const name = useSessionStore((state) => state.user?.name);

  if (dna.missing > 0) {
    return (
      <FeedbackState
        icon={Dna}
        titleAs="h2"
        title={`${dna.missing === 1 ? 'Te falta' : 'Te faltan'} ${formatTitles(dna.missing)} para tener tu ADN`}
        description="Valora lo que ya conoces o trae las notas que has puesto en otros servicios."
      >
        <div className="flex flex-wrap justify-center gap-3">
          <Button as={Link} to="/descubrir" icon={Compass}>Descubrir títulos</Button>
          <Button as={Link} to="/importar" variant="secondary" icon={FileUp}>Importar mis notas</Button>
        </div>
      </FeedbackState>
    );
  }

  return (
    <>
      <SectionHead title="Tu ADN cultural" />
      <p className="text-small text-ink-muted">Sale de los {formatTitles(dna.rated)} que has valorado.</p>
      <ArchetypeCard archetype={dna.archetype} />
      <CulturalDnaCard dna={dna} />
      <ShareImageButtons content={buildDnaContent(name, dna)} filename="kudos-adn.png" />
      <PrivateDna {...dna} />
    </>
  );
};

export default GeneralDna;
