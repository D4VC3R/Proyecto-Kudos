import SectionHead from '../../components/ui/SectionHead.jsx';
import { SourceLink } from './ItemAttribution.jsx';

const GROUPS = [
  ['subscription', 'Suscripción'],
  ['free', 'Gratis'],
  ['rent', 'Alquiler'],
  ['buy', 'Compra'],
];

// Citar a JustWatch es obligatorio (legal/cumplimiento §1). TMDB no da enlaces a cada plataforma: solo el suyo.
const WatchProviders = ({ providers }) => (
  <section aria-labelledby="item-watch" className="mt-10 flex flex-col gap-4">
    <SectionHead id="item-watch" title="Dónde verla" />
    {GROUPS.filter(([key]) => providers[key].length > 0).map(([key, label]) => (
      <div key={key}>
        <h3 className="text-h3 text-ink">{label}</h3>
        <ul className="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3">
          {providers[key].map(({ id, name, logo_url: logoUrl }) => (
            <li key={id} className="flex min-w-0 items-center gap-2.5 text-small text-ink">
              <img
                src={logoUrl}
                alt=""
                width="40"
                height="40"
                loading="lazy"
                decoding="async"
                className="h-10 w-10 shrink-0 rounded-md border border-line bg-line"
              />
              <span className="min-w-0 wrap-break-word">{name}</span>
            </li>
          ))}
        </ul>
      </div>
    ))}
    <p className="text-small text-ink-muted">
      <SourceLink href={providers.link}>Ver las opciones en TMDB</SourceLink>
      <span aria-hidden="true"> · </span>
      Datos de <SourceLink href="https://www.justwatch.com/es">JustWatch</SourceLink>
    </p>
  </section>
);

export default WatchProviders;
