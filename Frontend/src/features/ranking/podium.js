// Medidas del podio (`Podium`), que su hueco de carga (`PodiumSkeleton`) repite para que nada salte al cargar.
export const PODIUM_GRID = '-mx-2.5 grid grid-cols-3 items-end gap-1 border-b border-line @md:mx-0 @md:gap-3';

// Sitio y alto de cada peldaño y tamaño de su imagen, según la forma de esta: una foto redonda o una carátula.
export const PODIUM_STEPS = {
  avatar: {
    1: { place: 'col-start-2 min-h-52 @md:min-h-64', image: 'h-16 w-16 @md:h-24 @md:w-24' },
    2: { place: 'col-start-1 min-h-44 @md:min-h-56', image: 'h-12 w-12 @md:h-18 @md:w-18' },
    3: { place: 'col-start-3 min-h-40 @md:min-h-48', image: 'h-12 w-12 @md:h-18 @md:w-18' },
  },
  poster: {
    1: { place: 'col-start-2 min-h-64 @md:min-h-80', image: 'aspect-poster w-20 @md:w-28' },
    2: { place: 'col-start-1 min-h-56 @md:min-h-68', image: 'aspect-poster w-16 @md:w-20' },
    3: { place: 'col-start-3 min-h-52 @md:min-h-60', image: 'aspect-poster w-16 @md:w-20' },
  },
};
