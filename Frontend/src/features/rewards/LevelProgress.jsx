import GoalProgress from './GoalProgress.jsx';

// Kudos que se llevan del nivel siguiente. En el último no hay (`null`) y no pinta nada.
const LevelProgress = ({ nextLevel }) => nextLevel && (
  <GoalProgress
    title={`Siguiente nivel: ${nextLevel.name}`}
    current={nextLevel.min_kudos - nextLevel.missing_kudos}
    goal={nextLevel.min_kudos}
  />
);

export default LevelProgress;
