import { AlertTriangle } from 'lucide-react';
import FeedbackState from './FeedbackState.jsx';

/** Lo que se ve en el sitio de unos datos que no han llegado. Admite las demás props de `FeedbackState`. */
const LoadError = (props) => (
  <FeedbackState icon={AlertTriangle} titleAs="h2" description="Inténtalo más tarde." {...props} />
);

export default LoadError;
