import { Link } from 'react-router-dom';
import Card from './Card.jsx';
import Skeleton from './Skeleton.jsx';

/**
 * Tarjeta que lleva a una página: icono, nombre y qué hay en ella.
 *
 * @param {object} props
 * @param {string | null} props.text `null` mientras carga: se reserva una línea.
 */
const LinkCard = ({ to, icon: Icon, title, text }) => (
  <Card as={Link} to={to} variant="interactive" className="px-4 py-3">
    <div className="flex items-center gap-2 font-semibold">
      <Icon size={20} className="shrink-0 text-accent" aria-hidden="true" />
      {title}
    </div>
    <div className="mt-1 min-h-lh text-small text-ink-muted">
      {text ?? <Skeleton className="h-lh w-3/4" />}
    </div>
  </Card>
);

export default LinkCard;
