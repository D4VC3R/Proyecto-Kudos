// Cabecera de una sección dentro de una página, con sus herramientas a la derecha (`children`).
const SectionHead = ({ id, title, as: Heading = 'h2', children }) => (
  <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-2 border-t border-rule pt-3">
    <Heading id={id} className="font-display text-h2 text-ink">{title}</Heading>
    {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
  </div>
);

export default SectionHead;
