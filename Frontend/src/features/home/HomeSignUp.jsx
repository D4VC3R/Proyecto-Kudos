import { Link, useLocation } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { buildAuthLinkState } from '../../lib/authRedirect.js';

// Sin sesión: para qué sirve Kudos además del catálogo.
const HomeSignUp = () => {
  const location = useLocation();

  return (
    <PageSection id="home-sign-up" title="Encuentra gente con tus gustos">
      <div className="flex flex-col items-start gap-4 md:flex-row md:items-center md:justify-between">
        <p className="max-w-2xl text-ink-muted">
          Kudos compara tus notas con las de los demás y te dice con quién coincides.
        </p>
        <Button as={Link} to="/register" state={buildAuthLinkState(location)} className="shrink-0">Crear cuenta</Button>
      </div>
    </PageSection>
  );
};

export default HomeSignUp;
