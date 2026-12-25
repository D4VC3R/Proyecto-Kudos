// Lo que cada persona decide compartir: campo del perfil en la API, nombre y qué verán los demás. El aviso de
// `wishlist_matches_enabled` es el texto legal aprobado: se publica literal.
export const SHARING_SETTINGS = {
  is_public: {
    label: 'Hacer público mi perfil',
    description: 'Cualquiera podrá ver en /u/tu_nombre tu avatar, tu biografía, tus mejores notas por categoría, tus listas públicas, tus reseñas y cuántos seguidores tienes. Quien te siga verá también tus valoraciones nuevas. Tu correo, tu ciudad y tu fecha de nacimiento nunca se muestran.',
  },
  show_dna: {
    label: 'Mostrar mi ADN',
    description: 'Si tu perfil es público, enseñará también tu reparto por categoría, tus géneros favoritos, tu década preferida, tu nota media frente a la de la comunidad y tu opinión más a contracorriente.',
  },
  wishlist_matches_enabled: {
    label: 'Mostrar coincidencias de mi wishlist a mis conexiones',
    description: 'Tus conexiones verán los títulos de tu wishlist que también estén en la suya. El resto sigue siendo privado.',
  },
  ratings_visible_to_connections: {
    label: 'Mis conexiones pueden ver mis notas',
    description: 'En la ficha de cada título que hayas valorado, tus conexiones verán tu nombre y tu nota.',
  },
};
