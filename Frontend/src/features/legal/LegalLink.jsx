import { FOCUS_RING } from '../../components/ui/styles.js';

// Los enlaces a otras webs se abren en otra pestaña; un `mailto:`, no.
const LegalLink = ({ href, children }) => (
  <a
    href={href}
    {...(href.startsWith('https:') && { target: '_blank', rel: 'noopener noreferrer' })}
    className={`rounded-sm font-semibold text-accent underline decoration-1 underline-offset-4 hover:decoration-2 ${FOCUS_RING}`}
  >
    {children}
  </a>
);

export default LegalLink;
