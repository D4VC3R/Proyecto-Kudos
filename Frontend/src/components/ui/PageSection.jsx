import SectionHead from './SectionHead.jsx';

// Sección de una página: título accesible, herramientas opcionales junto a él (las flechas de su fila) y contenido.
const PageSection = ({ id, title, tools, children }) => (
  <section aria-labelledby={id} className="flex flex-col gap-4">
    <SectionHead id={id} title={title}>{tools}</SectionHead>
    {children}
  </section>
);

export default PageSection;
