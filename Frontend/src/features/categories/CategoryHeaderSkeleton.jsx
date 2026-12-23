import React from "react";
import Skeleton from "../../components/ui/Skeleton.jsx";

// Cabecera de la categoría mientras carga: copia la de CategoryPage (PageHeader con antetítulo, título y descripción,
// y las tres tarjetas de ActionMenu) para que lo de debajo no baje al llegar. `title` mantiene un h1 para los
// lectores de pantalla.
const CategoryHeaderSkeleton = ({ title }) => (
  <div className="flex flex-col gap-7 pt-2">
    {title && <h1 className="sr-only">{title}</h1>}
    <div aria-hidden="true">
      <Skeleton className="mb-2 h-4 w-24" />
      <Skeleton className="h-8 w-3/4 max-w-lg md:h-14" />
      <Skeleton className="mt-3 h-20 w-full max-w-2xl md:h-14" />
    </div>
    <ul aria-hidden="true" className="grid grid-cols-1 gap-2 md:grid-cols-3">
      {Array.from({ length: 3 }, (_, i) => (
        <li key={i} className="flex items-start gap-3 rounded-md border border-line p-4">
          <Skeleton className="mt-0.5 h-5 w-5 shrink-0" />
          <div className="flex min-w-0 flex-1 flex-col gap-1">
            <Skeleton className="h-6 w-24" />
            <Skeleton className="h-10 w-full" />
          </div>
        </li>
      ))}
    </ul>
  </div>
);

export default CategoryHeaderSkeleton;
