import { Link } from 'react-router-dom';
import Avatar from '../../components/ui/Avatar.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';
import { hasText } from '../../lib/text.js';

const PORTRAIT = 'flex w-full flex-col items-center gap-2 text-small font-semibold text-ink';
const PHOTO = 'h-20 w-20 bg-line';

/** Reparto de la ficha. Solo enlaza a quien tiene página propia. */
const CastSection = ({ cast }) => (
  <PageSection id="item-cast" title="Reparto">
    <ul className="grid grid-cols-3 gap-x-3 gap-y-5 sm:grid-cols-5">
      {cast.map(({ id, name, slug, character, photo }) => (
        <li key={id} className="min-w-0 wrap-break-word text-center">
          {slug ? (
            <Link
              to={`/persona/${slug}`}
              className={`${PORTRAIT} rounded-md underline decoration-line-strong underline-offset-3 hover:text-accent ${FOCUS_RING}`}
            >
              <Avatar src={photo?.thumb} className={PHOTO} />
              <span className="max-w-full">{name}</span>
            </Link>
          ) : (
            <div className={PORTRAIT}>
              <Avatar src={photo?.thumb} className={PHOTO} />
              <span className="max-w-full">{name}</span>
            </div>
          )}
          {hasText(character) && <p className="mt-0.5 text-caption text-ink-muted">{character}</p>}
        </li>
      ))}
    </ul>
  </PageSection>
);

export default CastSection;
