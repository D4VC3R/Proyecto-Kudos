import clsx from 'clsx';

// Cabecera de una página: siempre lleva el único `h1`. `display` es la de la portada y `page` la del resto.
// Las acciones (`children`) van a la derecha desde `md`. Con `titleRef`, el título puede recibir el foco.
const PageHeader = ({ title, highlight, kicker, subtitle, size = 'page', titleRef, children }) => (
  <header className="flex flex-col justify-between gap-4 md:flex-row md:items-end">
    <div>
      {kicker && (
        <p className="mb-2 text-caption font-semibold uppercase tracking-widest text-kicker">{kicker}</p>
      )}
      <h1
        ref={titleRef}
        tabIndex={titleRef && -1}
        className={clsx('font-display text-ink focus:outline-hidden', size === 'display' ? 'text-display' : 'text-h1')}
      >
        {title} {highlight && <span className="text-accent">{highlight}</span>}
      </h1>
      {subtitle && <p className="mt-3 max-w-2xl text-lg text-ink-muted">{subtitle}</p>}
    </div>
    {children && <div className="flex flex-wrap gap-2 sm:gap-4">{children}</div>}
  </header>
);

export default PageHeader;
