import clsx from 'clsx';
import { Loader2 } from 'lucide-react';
import Button from './Button.jsx';

// Entrada en cascada: cada hijo directo de `[data-stagger]` aparece con el retraso que le pone `styles/base.css` por su posición.
const STAGGER = 'motion-safe:animate-stagger';

// Con `isLoading` el icono gira; con `isBoxed` va en una caja con borde.
const FeedbackState = ({
                         isLoading = false,
                         isBoxed = false,
                         icon: Icon = Loader2,
                         iconColorClass = 'bg-accent/10 text-accent',
                         title,
                         titleAs: Title = 'h1',
                         description,
                         actionText,
                         onAction,
                         customLayoutClass = '',
                         children
                       }) => {
  return (
    <div
      data-stagger
      role={isLoading ? 'status' : undefined}
      className={clsx(
        'flex flex-col items-center text-center',
        isBoxed && 'rounded-md border border-line bg-surface p-8 sm:p-12',
        customLayoutClass,
      )}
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