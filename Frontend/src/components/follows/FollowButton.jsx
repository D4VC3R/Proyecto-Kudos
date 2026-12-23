import React from 'react';
import { UserMinus, UserPlus } from 'lucide-react';
import Button from '../ui/Button.jsx';
import { useFollow, useUnfollow } from '../../hooks/follows/useFollowMutations.js';

const FollowButton = ({ userId, name, isFollowing }) => {
  const { mutate: follow, isPending: isStarting } = useFollow();
  const { mutate: unfollow, isPending: isStopping } = useUnfollow();
  const isPending = isStarting || isStopping;
  const label = isFollowing ? 'Dejar de seguir' : 'Seguir';

  const handleClick = () => {
    if (isPending) return;
    (isFollowing ? unfollow : follow)(userId);
  };

  // `aria-disabled` y no `isLoading`: con `disabled` perdería el foco, y al terminar sigue siendo el mismo botón.
  return (
    <Button
      variant={isFollowing ? 'secondary' : 'primary'}
      icon={isFollowing ? UserMinus : UserPlus}
      aria-disabled={isPending || undefined}
      aria-label={`${label} a ${name}`}
      onClick={handleClick}
    >
      {label}
    </Button>
  );
};

export default FollowButton;
