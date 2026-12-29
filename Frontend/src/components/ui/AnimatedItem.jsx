import clsx from 'clsx';

// Entrada con un efecto de profundidad. Para que se repita al cambiar de ítem, quien lo usa le da a él o a su contenedor
// una `key` con el id: con un ítem nuevo se monta de nuevo.
const AnimatedItem = ({ className, children }) => {
    return (
        <div className={clsx('motion-safe:animate-zoom-in motion-reduce:animate-fade-short', className)}>
            {children}
        </div>
    );
};

export default AnimatedItem;
