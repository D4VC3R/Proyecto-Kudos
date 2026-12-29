import { Link } from 'react-router-dom';
import Avatar from '../../components/ui/Avatar.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { formatRoles } from './people.js';
import { usePersonLink } from './usePersonLink.js';

const PersonResult = ({ person }) => {
  const { linkProps, imageStyle } = usePersonLink(person);
  return (
    <Link {...linkProps} className={`group flex items-center gap-4 rounded-md ${FOCUS_RING}`}>
      <Avatar src={person.photo?.thumb} className="h-20 w-20 bg-line" style={imageStyle} />
      <span className="min-w-0 wrap-break-word">
        <span className="block text-body font-semibold text-ink underline-offset-3 group-hover:underline">{person.name}</span>
        <span className="block text-small text-ink-muted">{formatRoles(person.roles)}</span>
      </span>
    </Link>
  );
};

/** Personas con página cuyo nombre coincide con la búsqueda. */
const PeopleResults = ({ people }) => (
  <ul aria-label="Personas" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    {people.map((person) => (
      <li key={person.id} className="min-w-0">
        <PersonResult person={person} />
      </li>
    ))}
  </ul>
);

export default PeopleResults;
