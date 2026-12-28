import clsx from 'clsx';

// Envuelve cada ítem votable para que entre con un efecto de profundidad al cambiar de ítem. Quien lo usa le da
// `key={item.id}`: con un ítem nuevo se monta de nuevo y la animación (`animate-zoom-in`, CSS) se repite.
const AnimatedItem = ({ className = 'w-full flex justify-center', children }) => {
    return (
        <div className={clsx('motion-safe:animate-zoom-in motion-reduce:animate-fade-short', className)}>
            {children}
        </div>
    );
};

export default AnimatedItem;
