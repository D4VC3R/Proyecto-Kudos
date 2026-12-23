import { ArrowLeft } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import Button from './Button.jsx';

const BackButton = () => {
  const navigate = useNavigate();

  return (
    <Button variant="ghost" icon={ArrowLeft} className="w-fit self-start" onClick={() => navigate(-1)}>
      Volver
    </Button>
  );
};

export default BackButton;
