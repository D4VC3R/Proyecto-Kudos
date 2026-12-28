import { useParams } from 'react-router-dom';
import clsx from 'clsx';
import ErrorPage from '../../components/ui/ErrorPage.jsx';
import HeaderSkeleton from '../../components/ui/HeaderSkeleton.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import SliderSkeleton from '../../components/ui/SliderSkeleton.jsx';
import PersonPhoto from './PersonPhoto.jsx';
import ItemAttribution from '../items/ItemAttribution.jsx';
import ItemFacts from '../items/ItemFacts.jsx';
import ItemGrid from '../items/ItemGrid.jsx';
import { useArrivalTransition } from '../../hooks/useArrivalTransition.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { usePerson } from './usePersonQueries.js';
import { getPersonFacts } from './people.js';
import { hasText } from '../../lib/text.js';
import { SITE_NAME } from '../../lib/site.js';

const FILMOGRAPHY = [
  { role: 'director', title: 'Dirección' },
  { role: 'creator', title: 'Creación' },
  { role: 'cast', title: 'Interpretación' },
];

const PersonPage = () => {
  const { slug } = useParams();
  const { data: person, isLoading, isPlaceholderData, error } = usePerson(slug);
  // La transición ya anima la entrada: el fundido de la página la retrasaría.
  const { arrivedWithTransition } = useArrivalTransition();

  useDocumentMeta(person ? {
    title: `${person.name} · ${SITE_NAME}`,
    description: `Películas y series de ${person.name} en ${SITE_NAME}, con la nota de la comunidad.`,
  } : null);

  if (isLoading) {
    return (
      <div className="flex min-h-loading w-full flex-col gap-8">
        <HeaderSkeleton title="Cargando la página" />
        <SliderSkeleton />
      </div>
    );
  }

  if (error?.status === 404) return <ErrorPage />;

  if (!person) {
    return <LoadError titleAs="h1" title="No se ha podido cargar la página" customLayoutClass="min-h-loading" />;
  }

  return (
    <div
      aria-busy={isPlaceholderData || undefined}
      className={clsx('flex min-h-loading w-full flex-col gap-10 pb-6', !arrivedWithTransition && 'animate-fade-in')}
    >
      <div className="flex flex-col gap-6 sm:flex-row md:gap-8">
        <PersonPhoto key={slug} photo={person.photo} preview={isPlaceholderData} />
        {/* Alineado arriba y no centrado: el nombre se movería al llegar los datos, que ocupan más o menos según la persona. */}
        <div className="min-w-0 flex-1 wrap-break-word md:pt-4.5">
          <PageHeader title={person.name} />
          {isPlaceholderData ? <Skeleton className="mt-5 h-16.5" /> : <ItemFacts entries={getPersonFacts(person)} />}
        </div>
      </div>

      {isPlaceholderData ? (
        <>
          <div className="flex flex-col gap-3 border-t border-rule pt-3">
            <Skeleton className="h-7 w-32 md:h-10" />
            <Skeleton className="h-4 w-full max-w-prose" />
            <Skeleton className="h-4 w-11/12 max-w-prose" />
            <Skeleton className="h-4 w-4/5 max-w-prose" />
          </div>
          <SliderSkeleton />
        </>
      ) : (
        <>
          {hasText(person.biography) && (
            <PageSection id="person-biography" title="Biografía">
              <p className="max-w-prose whitespace-pre-line text-body leading-relaxed text-ink">{person.biography.trim()}</p>
            </PageSection>
          )}

          {FILMOGRAPHY.filter(({ role }) => person.filmography[role].length > 0).map(({ role, title }) => (
            <PageSection key={role} id={`person-${role}`} title={title}>
              <ItemGrid items={person.filmography[role]} />
            </PageSection>
          ))}

          <div className="border-t border-line pt-3">
            <ItemAttribution attribution={person.attribution} />
          </div>
        </>
      )}
    </div>
  );
};

export default PersonPage;
