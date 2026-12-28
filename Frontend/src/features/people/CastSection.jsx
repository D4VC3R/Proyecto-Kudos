import { Link } from 'react-router-dom';
import Avatar from '../../components/ui/Avatar.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { hasText } from '../../lib/text.js';
import { usePersonLink } from './usePersonLink.js';

const PORTRAIT = 'flex w-full flex-col items-center gap-2 text-small font-semibold text-ink';

const Portrait = ({ person, photoStyle }) => (
  <>
    <Avatar src={person.photo?.thumb} className="h-20 w-20 bg-line" style={photoStyle} />
    <span className="max-w-full">{person.name}</span>
  </>
);

const PortraitLink = ({ person }) => {
  const { linkProps, imageStyle } = usePersonLink(person);
  return (
    <Link
      {...linkProps}
      className={`${PORTRAIT} rounded-md underline decoration-line-strong underline-offset-3 hover:text-accent ${FOCUS_RING}`}
    >
      <Portrait person={person} photoStyle={imageStyle} />
    </Link>
  );
};

/** Reparto de la ficha. Solo enlaza a quien tiene página propia. */
const CastSection = ({ cast }) => (
  <PageSection id="item-cast" title="Reparto">
    <ul className="grid grid-cols-3 gap-x-3 gap-y-5 sm:grid-cols-5">
      {cast.map((person) => (
        <li key={person.id} className="min-w-0 wrap-break-word text-center">
          {person.slug ? <PortraitLink person={person} /> : <div className={PORTRAIT}><Portrait person={person} /></div>}
          {hasText(person.character) && <p className="mt-0.5 text-caption text-ink-muted">{person.character}</p>}
        </li>
      ))}
    </ul>
  </PageSection>
);

export default CastSection;
