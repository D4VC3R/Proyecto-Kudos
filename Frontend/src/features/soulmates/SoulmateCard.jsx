import React from 'react';
import { Link } from 'react-router-dom';
import { X } from 'lucide-react';
import { resolveCategoryIcon } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';
import { hasText } from '../../lib/text.js';
import ConnectButton from '../connections/ConnectButton.jsx';
import PersonCardHeader from '../connections/PersonCardHeader.jsx';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import Chip from '../../components/ui/Chip.jsx';

/**
 * Persona afín. La biografía y el enlace al perfil solo llegan si es público.
 *
 * @param {object} props
 * @param {object} props.person Persona de GET /soulmates.
 * @param {(person: object) => void} props.onDismissClick
 * @param {(person: object) => void} props.onRemoved Se llama al conectar con esa persona o al bloquearla: sale de la lista.
 */
const SoulmateCard = ({ person, onDismissClick, onRemoved }) => (
  <Card as="li" className="flex flex-col gap-4 p-6">
    <PersonCardHeader person={person} onBlocked={onRemoved} />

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

    <div className="mt-auto flex flex-wrap items-center gap-3">
      <ConnectButton
        path={`/connections/${person.id}`}
        name={person.name}
        isInterested={person.interested}
        onConnected={() => onRemoved(person)}
      />
      <Button
        variant="secondary"
        icon={X}
        aria-label={`No me interesa: ${person.name}`}
        onClick={() => onDismissClick(person)}
      >
        No me interesa
      </Button>
    </div>
  </Card>
);

export default SoulmateCard;
