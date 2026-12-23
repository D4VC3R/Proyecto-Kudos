import React from 'react';
import { Link } from 'react-router-dom';
import { AlertCircle, Compass, Dna, FileUp, Loader2 } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import ShareImageButtons from '../share/ShareImageButtons.jsx';
import CulturalDnaCard from './CulturalDnaCard.jsx';
// Hooks
import { useProfileDna } from './useUserQueries.js';
import { formatTitles } from '../../lib/share/culturalDna.js';
import { buildDnaContent } from '../../lib/share/shareImageContent.js';
import { useSessionStore } from '../../store/useSessionStore.js';

// Pestaña "Mi ADN" del perfil.
const MyDnaPage = () => {
  const { data: dna, isLoading, isError } = useProfileDna();
  const name = useSessionStore((state) => state.user?.name);

  if (isLoading) return <FeedbackState icon={Loader2} isLoading />;

  if (isError) {
    return (
      <FeedbackState
        icon={AlertCircle}
        titleAs="h2"
        title="No hemos podido cargar tu ADN"
        description="Inténtalo más tarde."
      />
    );
  }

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
    <div className="flex flex-col gap-6">
      <SectionHead title="Tu ADN cultural" />
      <p className="text-small text-ink-muted">Sale de los {formatTitles(dna.rated)} que has valorado.</p>
      <CulturalDnaCard dna={dna} />
      <ShareImageButtons content={buildDnaContent(name, dna)} filename="kudos-adn.png" />
    </div>
  );
};

export default MyDnaPage;
