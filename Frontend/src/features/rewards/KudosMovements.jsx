import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { Star } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import UserLink from '../../components/ui/UserLink.jsx';
import { FOCUS_RING } from '../../components/ui/styles.js';

const SUBJECT_PATHS = {
  item: ({ id, category_slug: categorySlug }) => `/${categorySlug}/item/${id}`,
  list: ({ slug }) => `/listas/${slug}`,
};

// El título, la lista o la persona del movimiento.
const MovementSubject = ({ subject }) => {
  if (subject.type === 'user') return <UserLink username={subject.username} underlined>{subject.name}</UserLink>;

  return (
    <Link to={SUBJECT_PATHS[subject.type](subject)} className={`rounded-sm underline underline-offset-3 ${FOCUS_RING}`}>
      {subject.name}
    </Link>
  );
};

const KudosMovements = ({ days, meta, isError, isChangingPage, onPageChange }) => {
  const renderContent = () => {
    if (isError) return <LoadError titleAs="h3" title="No se han podido cargar tus movimientos" />;
    if (meta.total === 0) {
      return (
        <FeedbackState icon={Star} titleAs="h3" title="Todavía no hay movimientos" description="Valora un título y aquí verás tus primeros kudos.">
          <Button as={Link} to="/descubrir">Descubrir títulos</Button>
        </FeedbackState>
      );
    }

    return (
      <div aria-busy={isChangingPage || undefined} className={clsx('flex flex-col gap-6', isChangingPage && 'opacity-60')}>
        {days.map(({ day, title, movements }) => (
          <section key={day} aria-labelledby={`kudos-${day}`}>
            <h3 id={`kudos-${day}`} className="text-h3 text-ink">{title}</h3>
            <ul className="mt-1 divide-y divide-line">
              {movements.map(({ id, label, kudos_amount: amount, subject }) => (
                <li key={id} className="flex items-center justify-between gap-4 py-3">
                  <div className="min-w-0 wrap-anywhere">
                    <p className="text-body text-ink">{label}</p>
                    {subject && <p className="text-small text-ink-muted"><MovementSubject subject={subject} /></p>}
                  </div>
                  <KudosBadge value={`+${amount}`} className="shrink-0" />
                </li>
              ))}
            </ul>
          </section>
        ))}
        <Pagination meta={meta} onPageChange={onPageChange} />
      </div>
    );
  };

  return <PageSection id="kudos-movements" title="Movimientos">{renderContent()}</PageSection>;
};

export default KudosMovements;
