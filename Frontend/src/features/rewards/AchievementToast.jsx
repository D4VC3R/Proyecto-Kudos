import Medal from './Medal.jsx';

// Contenido del toast que celebra los niveles y las insignias que acaban de llegar, con el texto de sus avisos.
const AchievementToast = ({ notifications }) => (
  <span className="flex flex-col gap-3">
    {notifications.map(({ id, data }) => (
      <span key={id} className="flex items-center gap-3">
        <Medal name={data.badge ?? 'level'} className="motion-safe:animate-zoom-in" />
        <span className="min-w-0">
          <span className="block font-semibold">{data.title}</span>
          <span className="block">{data.message}</span>
        </span>
      </span>
    ))}
  </span>
);

export default AchievementToast;
