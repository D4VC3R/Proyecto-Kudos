import React, { useId, useState } from 'react';
import clsx from 'clsx';
import { FileUp, Loader2 } from 'lucide-react';

// El campo nativo ocupa toda la zona, transparente: el clic, el teclado y soltar un archivo encima los resuelve él.
const ImportFileField = ({ onSelect, isUploading, error }) => {
  const id = useId();
  const [isDragging, setIsDragging] = useState(false);
  const Icon = isUploading ? Loader2 : FileUp;

  const handleChange = (event) => {
    const [file] = event.target.files;
    if (file && !isUploading) onSelect(file);
    // Sin vaciarlo, volver a elegir el mismo archivo no avisaría.
    event.target.value = '';
  };

  return (
    <div>
      <div
        className={clsx(
          'relative flex flex-col items-center gap-2 rounded-md border border-dashed px-4 py-8 text-center transition-colors',
          'has-focus-visible:ring-2 has-focus-visible:ring-offset-2',
          isDragging ? 'border-accent bg-accent/10' : 'border-line-strong bg-surface hover:border-ink',
        )}
      >
        <Icon aria-hidden="true" size={28} className={clsx('text-accent', isUploading && 'animate-spin')} />
        <label htmlFor={id} className="text-body font-semibold text-ink">
          {isUploading ? 'Leyendo el archivo…' : 'Elige tu archivo o arrástralo aquí'}
        </label>
        <p id={`${id}-hint`} className="text-small text-ink-muted">CSV o ZIP, de 5 MB como mucho</p>
        <input
          id={id}
          type="file"
          accept=".csv,.zip,text/csv,application/zip"
          aria-describedby={error ? `${id}-hint ${id}-error` : `${id}-hint`}
          aria-invalid={error ? 'true' : undefined}
          onChange={handleChange}
          onDragEnter={() => setIsDragging(true)}
          onDragLeave={() => setIsDragging(false)}
          onDrop={() => setIsDragging(false)}
          className="absolute inset-0 h-full w-full cursor-pointer opacity-0"
        />
      </div>
      {error && <p id={`${id}-error`} role="alert" className="mt-2 text-small font-semibold text-danger">{error}</p>}
    </div>
  );
};

export default ImportFileField;
