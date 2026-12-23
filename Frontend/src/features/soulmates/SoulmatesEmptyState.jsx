import React from 'react';
import { Link } from 'react-router-dom';
import { UsersRound } from 'lucide-react';
import { getProfileTabPath } from '../profile/profileTabs.js';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';

const LAYOUT = 'rounded-md border border-line bg-surface p-8 sm:p-12';

/**
 * Por qué no hay nadie: faltan votos, no hay nadie en la categoría del filtro o aún no hay personas afines.
 *
 * @param {object} props
 * @param {number} props.missingVotes Títulos que faltan por valorar para poder comparar.
 * @param {object | null} props.category Categoría del filtro.
 */
const SoulmatesEmptyState = ({ missingVotes, category, onClearCategory }) => {
  if (missingVotes === 0 && category) {
    return (
      <FeedbackState
        icon={UsersRound}
        title={`No hay nadie afín en ${category.name}`}
        titleAs="h2"
        description="Prueba con otra categoría o quita el filtro."
        customLayoutClass={LAYOUT}
      >
        <Button variant="secondary" onClick={onClearCategory}>Quitar filtro</Button>
      </FeedbackState>
    );
  }

  const missing = missingVotes === 1 ? 'Te falta 1 voto' : `Te faltan ${missingVotes} votos`;

  return (
    <FeedbackState
      icon={UsersRound}
      title={missingVotes > 0 ? missing : 'Aún no hay nadie'}
      titleAs="h2"
      description={missingVotes > 0
        ? 'Con ellos podremos comparar tus gustos con los de otras personas.'
        : 'Nadie con gustos parecidos a los tuyos lo ha activado todavía. Cuantos más títulos valores, más fácil será encontraros.'}
      customLayoutClass={LAYOUT}
    >
      <div className="flex flex-wrap justify-center gap-3">
        <Button as={Link} to="/descubrir">Votar</Button>
        <Button as={Link} to="/importar" variant="secondary">Importar notas</Button>
        <Button as={Link} to={getProfileTabPath('compare')} variant="secondary">Compara tus gustos</Button>
      </div>
    </FeedbackState>
  );
};

export default SoulmatesEmptyState;
