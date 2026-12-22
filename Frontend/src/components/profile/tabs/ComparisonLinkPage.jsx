import React from 'react';
import { AlertCircle, Loader2 } from 'lucide-react';
// Componentes
import FadeUp from '../../animations/FadeUp.jsx';
import FeedbackState from '../../ui/FeedbackState.jsx';
import ComparisonLinkCard from '../ComparisonLinkCard.jsx';
// Hooks
import { useComparisonLink } from '../../../hooks/comparison/useComparisonQueries.js';

// Pestaña "Compara tus gustos" del perfil.
const ComparisonLinkPage = () => {
  const { data: link, isLoading, isError } = useComparisonLink();

  if (isLoading) return <FeedbackState icon={Loader2} isLoading />;

  if (isError) {
    return (
      <FeedbackState
        icon={AlertCircle}
        titleAs="h2"
        title="No hemos podido cargar tu enlace"
        description="Inténtalo más tarde."
      />
    );
  }

  return (
    <FadeUp>
      <ComparisonLinkCard code={link.code} />
    </FadeUp>
  );
};

export default ComparisonLinkPage;
