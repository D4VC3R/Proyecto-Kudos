import { useParams } from 'react-router-dom';
import Avatar from '../../components/ui/Avatar.jsx';
import ErrorPage from '../../components/ui/ErrorPage.jsx';
import HeaderSkeleton from '../../components/ui/HeaderSkeleton.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import SliderSkeleton from '../../components/ui/SliderSkeleton.jsx';
import ItemAttribution from '../items/ItemAttribution.jsx';
import ItemFacts from '../items/ItemFacts.jsx';
import ItemGrid from '../items/ItemGrid.jsx';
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
  const { data: person, isLoading, error } = usePerson(slug);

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
    <div className="flex min-h-loading w-full animate-fade-in flex-col gap-10 pb-6">
      <div className="flex flex-col gap-6 sm:flex-row sm:items-center md:gap-8">
        <Avatar
          src={person.photo?.large}
          className="h-32 w-32 bg-line md:h-44 md:w-44"
          loading="eager"
          fetchPriority="high"
        />
        <div className="min-w-0 flex-1 wrap-break-word">
          <PageHeader title={person.name} />
          <ItemFacts entries={getPersonFacts(person)} />
        </div>
      </div>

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
    </div>
  );
};

export default PersonPage;
