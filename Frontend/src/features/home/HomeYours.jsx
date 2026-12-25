import { Link } from 'react-router-dom';
import { Dna, UsersRound } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import { useHomeYours } from './useHomeYours.js';

const YoursLink = ({ to, icon: Icon, title, text }) => (
  <li>
    <Card as={Link} to={to} variant="interactive" className="px-4 py-3">
      <div className="flex items-center gap-2 font-semibold">
        <Icon size={20} className="shrink-0 text-accent" aria-hidden="true" />
        {title}
      </div>
      <div className="mt-1 min-h-lh text-small text-ink-muted">
        {text ?? <Skeleton className="h-lh w-3/4" />}
      </div>
    </Card>
  </li>
);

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
        <YoursLink to="/profile/dna" icon={Dna} title="Tu ADN" text={dnaText} />
        <YoursLink to="/almas-gemelas" icon={UsersRound} title="Almas gemelas" text={soulmatesText} />
      </ul>
    </PageSection>
  );
};

export default HomeYours;
