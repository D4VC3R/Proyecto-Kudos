/** Qué hay en cada grupo de «Mi Kudos» (`useMyKudosGroups`). `profile` puede no haber llegado. */
export const getGroupTexts = (profile) => ({
  tastes: 'Lo que has valorado, lo que quieres ver y lo que tus notas dicen de ti.',
  social: profile?.soulmates_enabled === false
    ? 'Ya puedes seguir a alguien o comparar gustos. Para lo demás, activa «Almas gemelas» en su página o en Ajustes.'
    : 'Quién coincide contigo, con quién has conectado, vuestros mensajes y a quién sigues.',
  account: 'Tus datos, los kudos que ganas al participar y, en Ajustes, lo que compartes.',
});
