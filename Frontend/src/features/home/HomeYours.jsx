import { Link } from 'react-router-dom';
import { Dna, UsersRound } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import LinkCard from '../../components/ui/LinkCard.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { useHomeYours } from './useHomeYours.js';

// Con sesión: el ADN, las almas gemelas y los mensajes sin leer, cada uno con el enlace a su página.
const HomeYours = () => {
  const { dnaText, soulmatesText, unreadText } = useHomeYours();

  return (
    <PageSection
      id="home-yours"
      title="Lo tuyo"
      tools={unreadText && <Button as={Link} to="/mensajes" variant="link">{unreadText}</Button>}
    >
      <ul className="grid gap-2 md:grid-cols-2">
        <li><LinkCard to="/profile/dna" icon={Dna} title="Tu ADN" text={dnaText} /></li>
        <li><LinkCard to="/almas-gemelas" icon={UsersRound} title="Almas gemelas" text={soulmatesText} /></li>
      </ul>
    </PageSection>
  );
};

export default HomeYours;
