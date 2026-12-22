import React from 'react';
import { Link } from 'react-router-dom';
import { UserCircle, X } from 'lucide-react';
import { resolveCategoryIcon } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';
import { hasText } from '../../lib/text.js';
import Button from '../ui/Button.jsx';
import Card from '../ui/Card.jsx';
import Chip from '../ui/Chip.jsx';
import StorageImage from '../ui/StorageImage.jsx';
import UserLink from '../ui/UserLink.jsx';

/**
 * Persona afín. La biografía y el enlace al perfil solo llegan si es público.
 *
 * @param {object} props
 * @param {object} props.person Persona de GET /soulmates.
 * @param {(person: object) => void} props.onDismissClick
 */
const SoulmateCard = ({ person, onDismissClick }) => (
  <Card as="li" className="flex flex-col gap-4 p-6">
    <div className="flex items-center gap-4">
      <div className="h-14 w-14 shrink-0 overflow-hidden rounded-full border border-line bg-canvas text-ink-muted">
        <StorageImage src={person.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
      </div>
      <div className="min-w-0">
        <h2 className="wrap-break-word font-display text-h3 text-ink">
          <UserLink username={person.username}>{person.name}</UserLink>
        </h2>
        <p className="text-small text-ink-muted">
          <span className="font-display text-h3 font-semibold tabular-nums text-stamp">{person.percentage} %</span> de afinidad
        </p>
      </div>
    </div>

    {hasText(person.biography) && <p className="whitespace-pre-line wrap-break-word text-ink">{person.biography}</p>}

    {person.categories.length > 0 && (
      <ul className="flex flex-wrap gap-x-5 gap-y-2">
        {person.categories.map(({ category, percentage }) => {
          const CategoryIcon = resolveCategoryIcon(category);
          return (
            <li key={category.id} className="inline-flex items-center gap-2 text-small text-ink">
              <CategoryIcon size={16} aria-hidden="true" className="text-ink-muted" />
              {category.name}
              <span className="font-semibold tabular-nums text-stamp">{percentage} %</span>
            </li>
          );
        })}
      </ul>
    )}

    {person.matches.length > 0 && (
      <div className="flex flex-col gap-2">
        <h3 className="text-small font-semibold text-ink">Por qué sois afines</h3>
        <p className="text-small text-ink-muted">Os ha gustado a los dos:</p>
        <ul className="flex flex-wrap gap-2">
          {person.matches.map((item) => (
            <li key={item.id} className="max-w-full">
              <Chip as={Link} to={buildItemUrl(item)} className="max-w-full whitespace-normal wrap-break-word">{item.name}</Chip>
            </li>
          ))}
        </ul>
      </div>
    )}

    <Button
      variant="secondary"
      icon={X}
      className="mt-auto self-start"
      aria-label={`No me interesa: ${person.name}`}
      onClick={() => onDismissClick(person)}
    >
      No me interesa
    </Button>
  </Card>
);

export default SoulmateCard;
