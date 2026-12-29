import Checkbox from '../../components/ui/Checkbox.jsx';
import ImportCover from './ImportCover.jsx';

// Fila de la lista. Con `onToggle` toda ella es la etiqueta de su casilla, para acertar con el pulgar.
const ImportListRow = ({ row, categoryName, onToggle }) => {
  // Una búsqueda anterior a que se guardara el título encontrado no trae `match`.
  const { name, year, thumb } = row.match ?? { name: row.title, year: row.year };

  const content = (
    <span className="flex min-w-0 flex-1 items-center gap-3 text-small">
      <ImportCover name={name} category={row.category} thumb={thumb} />
      <span className="flex min-w-0 flex-1 flex-col gap-1">
        <span className="break-words font-semibold text-ink">{name}</span>
        <span className="text-ink-muted">{[year, categoryName].filter(Boolean).join(' · ')}</span>
        {row.title !== name && <span className="break-words text-ink-muted">La tenías como «{row.title}»</span>}
      </span>
      {onToggle && (row.saved_rating === null ? (
        <span className="shrink-0 text-ink-muted">Quiero verlo</span>
      ) : (
        <span className="shrink-0 font-display text-h3 tabular-nums text-ink">
          {row.saved_rating}<span className="sr-only"> de 100</span>
        </span>
      ))}
    </span>
  );

  return (
    <li className="py-3">
      {onToggle ? (
        <Checkbox
          label={content}
          checked={row.status === 'found'}
          onChange={(event) => onToggle(row.row, event.target.checked)}
        />
      ) : content}
    </li>
  );
};

export default ImportListRow;
