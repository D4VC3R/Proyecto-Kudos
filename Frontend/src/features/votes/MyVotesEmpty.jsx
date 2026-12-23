import React from 'react';
import { ThumbsUp } from 'lucide-react';
import { Link } from 'react-router-dom';

import  FeedbackState  from '../../components/ui/FeedbackState.jsx';
import Button from "../../components/ui/Button.jsx";

const MyVotesEmpty = () => {
  return (
    <FeedbackState
        icon={ThumbsUp}
        titleAs="h3"
        title="No tienes votos registrados"
        description="Aún no has valorado ningún ítem."
        customLayoutClass="rounded-md border border-line bg-surface p-12"
    >
      <Button as={Link} to="/descubrir" variant="primary" size="lg">
        Comenzar a votar
      </Button>
    </FeedbackState>
  );
};

export default MyVotesEmpty;
