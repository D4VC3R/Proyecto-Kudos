import React from "react";
import Skeleton from "./Skeleton.jsx";

// Esqueleto de una sección con una fila de tarjetas (HomeRowSection): filete y título arriba y pósters con su
// título, su meta y su sello debajo. Usa la misma rejilla y las mismas alturas que la fila real (el título a dos
// líneas, como la tarjeta más alta de una fila, y en `md` el alto de las flechas) para que nada salte al cargar.
const SliderSkeleton = () => (
  <div aria-hidden="true" className="flex flex-col gap-4">
    <div className="border-t border-rule pt-3">
      <Skeleton className="h-7 w-48 max-w-full md:h-10" />
    </div>
    <div className="-mx-4 grid auto-cols-row grid-flow-col gap-3 overflow-hidden px-4 pb-2.5 pt-0.5 md:-mx-6 md:auto-cols-row-md md:gap-4 md:px-6 lg:mx-0 lg:auto-cols-row-lg lg:px-0">
      {Array.from({ length: 6 }, (_, i) => (
        <div key={i} className="min-w-0">
          <Skeleton className="aspect-poster w-full border border-line" />
          <Skeleton className="mb-1 mt-2.5 h-10 w-3/4" />
          <Skeleton className="h-5 w-1/2" />
          <Skeleton className="mt-2 h-6 w-10" />
        </div>
      ))}
    </div>
  </div>
);

export default SliderSkeleton;
