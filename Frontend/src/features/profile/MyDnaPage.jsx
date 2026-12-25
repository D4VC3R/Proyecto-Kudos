import { useSearchParams } from 'react-router-dom';
import { AlertCircle, Dna } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import CategoryDna from './CategoryDna.jsx';
import GeneralDna from './GeneralDna.jsx';
// Hooks
import { useProfileDna } from './useUserQueries.js';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';

// Pestaña "Mi ADN" del perfil. La vista vive en la URL (`?category=series`); sin categoría o con una que no existe, la general.
const MyDnaPage = () => {
  const { data: dna, isLoading, isError } = useProfileDna();
  const [searchParams, setSearchParams] = useSearchParams();

  if (isLoading) return <FeedbackState isLoading />;

  if (isError) return <LoadError icon={AlertCircle} title="No se ha podido cargar tu ADN" />;

  const selected = dna.by_category.find(({ category }) => category.slug === searchParams.get('category'));
  const views = [{ name: 'General', icon: Dna }, ...dna.by_category.map(({ category: { name, slug, icon } }) => (
    { name, slug, icon: resolveCategoryIcon({ slug, icon }) }
  ))];

  const changeView = (slug) => setSearchParams(slug ? { category: slug } : {}, { replace: true, preventScrollReset: true });

  return (
    <div className="flex flex-col gap-6">
      <div role="group" aria-label="Vista de tu ADN" className="flex flex-wrap gap-2">
        {views.map(({ name, slug, icon }) => (
          <Button
            key={name}
            variant="secondary"
            icon={icon}
            aria-pressed={slug === selected?.category.slug}
            onClick={() => changeView(slug)}
          >
            {name}
          </Button>
        ))}
      </div>
      {selected ? <CategoryDna {...selected} /> : <GeneralDna dna={dna} />}
    </div>
  );
};

export default MyDnaPage;
