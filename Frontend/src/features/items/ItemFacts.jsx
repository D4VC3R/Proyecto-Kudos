import { Fragment } from 'react';
import { Link } from 'react-router-dom';
import { findLinkedPerson } from '../people/people.js';
import { usePersonLink } from '../people/usePersonLink.js';
import { FOCUS_RING } from '../../components/ui/styles.js';

const LINK = `rounded-sm text-accent underline decoration-1 underline-offset-3 hover:decoration-2 ${FOCUS_RING}`;

const PersonLink = ({ person }) => {
  const { linkProps } = usePersonLink(person);
  return <Link {...linkProps} className={LINK}>{person.name}</Link>;
};

// Datos de la ficha (duración, país, fecha…) en una cuadrícula de etiqueta y valor. Con `people`, las personas que
// tienen página van enlazadas.
const ItemFacts = ({ entries = [], people }) => {
  if (entries.length === 0) return null;

  return (
    <dl className="mt-5 grid grid-cols-2 gap-3 border-y border-line py-3 sm:grid-cols-3">
      {entries.map((entry) => (
        <div key={entry.key}>
          <dt className="text-caption font-semibold uppercase tracking-widest text-ink-muted">{entry.label}</dt>
          <dd className="mt-1 text-small text-ink">
            {entry.values.map((value, index) => {
              const person = findLinkedPerson(people, entry.key, value);
              return (
                <Fragment key={index}>
                  {index > 0 && ', '}
                  {person ? <PersonLink person={person} /> : value}
                </Fragment>
              );
            })}
          </dd>
        </div>
      ))}
    </dl>
  );
};

export default ItemFacts;
