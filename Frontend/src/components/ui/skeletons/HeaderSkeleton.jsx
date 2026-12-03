import React from "react";
import Skeleton from "./Skeleton.jsx";


// Mientras carga, la página no tiene su cabecera real: `title` mantiene un h1 para los lectores de pantalla.
const HeaderSkeleton = ({ title }) => {

  return (
    <div className="flex flex-col gap-4 border-b border-line pb-2 md:pb-4">
      {title && <h1 className="sr-only">{title}</h1>}
      <Skeleton className="h-12 w-3/4 max-w-lg md:h-16 rounded-xl"/>
      <Skeleton className="h-6 w-full max-w-2xl rounded-lg mt-2"/>
    </div>
  );

};

export default HeaderSkeleton;