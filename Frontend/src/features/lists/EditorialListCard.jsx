import { Link } from 'react-router-dom';
import Card from '../../components/ui/Card.jsx';
import ListCollage from './ListCollage.jsx';
import { ListCategories, ListItemCount } from './ListMeta.jsx';
import { hasText } from '../../lib/text.js';

// Tarjeta de una lista en la portada: un solo enlace con el collage de sus primeros ítems, título, descripción y meta.
// Todo son `span` porque dentro de un `<a>` no puede haber bloques de verdad.
const EditorialListCard = ({ list }) => (
  <Card as={Link} to={`/listas/${list.slug}`} variant="interactive" data-list-card className="grid gap-3">
    <ListCollage entries={list.items} />
    <span className="block font-display text-xl font-semibold leading-tight tracking-tight text-ink">{list.title}</span>
    {hasText(list.description) && (
      <span className="line-clamp-2 text-small text-ink-muted">{list.description}</span>
    )}
    <span className="flex flex-wrap items-center gap-2 text-small text-ink-muted">
      <span>
        {list.author ? `Lista de @${list.author.username}` : 'Lista editorial'}
        {' · '}
        <ListItemCount count={list.items_count} />
      </span>
      <ListCategories entries={list.items} />
    </span>
  </Card>
);

export default EditorialListCard;
