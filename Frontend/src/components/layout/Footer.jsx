import { Link } from 'react-router-dom';
import LogoMark from './LogoMark.jsx';
import ThemePicker from './theme/ThemePicker.jsx';
import { FOCUS_RING } from '../ui/styles.js';

const LINK = `rounded-sm underline underline-offset-4 hover:text-ink ${FOCUS_RING}`;
const NAV_LINK = `${LINK} py-2`;

const Footer = () => {
  const currentYear = new Date().getFullYear();

  return (
    <footer className="mt-auto shrink-0 border-t border-line">
      <div className="mx-auto w-full max-w-content px-4 md:px-6">
        {/* Una línea en escritorio; donde no cabe, el tema baja a la suya y, en el móvil, también los enlaces. */}
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-3">
          <div>
            <p className="flex items-center gap-2 font-display text-2xl font-semibold leading-none text-ink">
              <LogoMark size={24} />
              Kudos
            </p>
            <p className="mt-1 text-caption text-ink-muted">
              © {currentYear}{' '}
              {/* El nombre lleva al portfolio del autor, que tiene el caso de estudio de Kudos. */}
              <a
                href="https://dcerdan.es"
                target="_blank"
                rel="author noopener noreferrer"
                className={LINK}
                title="Portfolio de David Cerdán"
              >
                David Cerdán Valero
              </a>
            </p>
          </div>

          <nav aria-label="Sobre Kudos" className="flex flex-wrap gap-x-4 text-small text-ink-muted">
            <Link to="/como-funciona" className={NAV_LINK}>Cómo funciona</Link>
            <Link to="/privacidad" className={NAV_LINK}>Privacidad</Link>
            <Link to="/aviso-legal" className={NAV_LINK}>Aviso legal</Link>
            <a
              href="https://github.com/D4VC3R/Proyecto-Kudos"
              target="_blank"
              rel="noopener noreferrer"
              className={NAV_LINK}
              title="Ver código en GitHub"
            >
              GitHub
            </a>
          </nav>

          <ThemePicker />
        </div>

        <div className="flex flex-col gap-2 border-t border-line pb-6 pt-3 text-caption text-ink-muted sm:flex-row sm:items-center sm:gap-4 md:pb-10">
          <a
            href="https://www.themoviedb.org"
            target="_blank"
            rel="noopener noreferrer"
            className={`shrink-0 self-start rounded-sm sm:self-center ${FOCUS_RING}`}
            title="The Movie Database (TMDB)"
          >
            <img src="/tmdb-logo.svg" alt="The Movie Database (TMDB)" width="273" height="36" className="h-4 w-auto" />
          </a>
          {/* El margen derecho y el de abajo dejan sitio a «Volver arriba», que al final de la página taparía el aviso. */}
          <p className="pr-16">
            <span lang="en">This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.</span>
            {' '}
            Esta web usa TMDB y sus API, pero TMDB no la respalda, certifica ni aprueba. Datos de videojuegos de{' '}
            <a href="https://www.igdb.com" target="_blank" rel="noopener noreferrer" className={`font-semibold ${LINK}`}>
              IGDB.com
            </a>.
          </p>
        </div>
      </div>
    </footer>
  );
};

export default Footer;
