const LegalSection = ({ title, children }) => (
  <section>
    <h2 className="mb-2 font-display text-xl font-semibold text-ink">{title}</h2>
    {children}
  </section>
);

export default LegalSection;
