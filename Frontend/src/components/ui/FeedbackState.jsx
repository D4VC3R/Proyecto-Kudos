import clsx from 'clsx';
import Button from './Button.jsx';

// Entrada en cascada: cada hijo directo de `[data-stagger]` aparece con el retraso que le pone `styles/base.css` por su posición.
const STAGGER = 'motion-safe:animate-stagger';

const FeedbackState = ({
                         icon: Icon,
                         iconColorClass = 'bg-accent/10 text-accent',
                         title,
                         titleAs: Title = 'h1',
                         description,
                         actionText,
                         onAction,
                         isLoading = false,
                         customLayoutClass = '',
                         children
                       }) => {
  return (
    <div
      data-stagger
      role={isLoading ? 'status' : undefined}
      className={clsx("flex flex-col items-center text-center", customLayoutClass)}
    >
      <div className={STAGGER}>
        {isLoading ? (
          <Icon aria-hidden="true" className="h-16 w-16 animate-spin text-accent mb-6"/>
        ) : (
          <div
            className={clsx("mb-6 flex items-center justify-center relative rounded-full p-4", iconColorClass)}>
            <Icon aria-hidden="true" size={40} className="relative z-10"/>
          </div>
        )}
      </div>

      {title && (
        <div className={STAGGER}>
          <Title className="mb-2 font-display text-h2 text-ink">{title}</Title>
        </div>
      )}

      {description && (
        <div className={STAGGER}>
          <p className="text-ink-muted mb-6 font-medium max-w-sm text-center">{description}</p>
        </div>
      )}

      {children && <div className={clsx(STAGGER, 'w-full flex justify-center')}>{children}</div>}

      {actionText && onAction && (
        <div className={clsx(STAGGER, 'w-full')}>
          <Button
            onClick={onAction}
            isFullWidth
            variant="secondary"
          >
            {actionText}
          </Button>
        </div>
      )}
    </div>
  );
};

export default FeedbackState;