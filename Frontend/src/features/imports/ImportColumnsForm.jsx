import React, { useId } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import Button from '../../components/ui/Button.jsx';
import DataTable from '../../components/ui/DataTable.jsx';
import Radio from '../../components/ui/Radio.jsx';
import Select from '../../components/ui/Select.jsx';
import { FIELD_ERROR, FIELD_LABEL } from '../../components/ui/fieldStyles.js';
import ImportHeading from './ImportHeading.jsx';
import { IMPORT_SCALES } from './imports.js';
import { importColumnsSchema } from '../../lib/schemas.js';

// Un archivo con columnas que no se reconocen: se eligen a mano viendo sus primeras filas.
const ImportColumnsForm = ({ headingRef, file, columns, sample, onSubmit, onDiscard, isUploading, error }) => {
  const scaleErrorId = useId();
  const { register, handleSubmit, formState: { errors } } = useForm({
    resolver: zodResolver(importColumnsSchema),
    defaultValues: { title: '', rating: '', year: '', category: '' },
  });

  const names = columns.map((name, index) => name || `Columna ${index + 1}`);
  const options = names.map((label, index) => ({ value: String(index), label }));

  return (
    <section className="flex flex-col gap-6">
      <div className="flex flex-col gap-2">
        <ImportHeading headingRef={headingRef}>¿Qué hay en cada columna?</ImportHeading>
        <p className="text-body text-ink-muted">
          No hemos reconocido las columnas de <span className="break-words text-ink">{file.name}</span>. Estas son sus primeras filas:
        </p>
      </div>

      <DataTable
        caption="Primeras filas del archivo"
        columns={names.map((header, index) => ({ id: index, header, cell: (row) => row.cells[index] }))}
        rows={sample.map((cells, id) => ({ id, cells }))}
      />

      <form noValidate onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-6">
        <div className="grid gap-4 sm:grid-cols-2">
          <Select label="Título" placeholder="Elige una columna" options={options} registration={register('title')} error={errors.title} />
          <Select label="Nota" placeholder="Elige una columna" options={options} registration={register('rating')} error={errors.rating} />
          <Select label="Año (opcional)" placeholder="Ninguna" options={options} registration={register('year')} />
          <Select label="Categoría (opcional)" placeholder="Ninguna" options={options} registration={register('category')} />
        </div>

        <fieldset aria-describedby={errors.scale ? scaleErrorId : undefined}>
          <legend className={`mb-2 ${FIELD_LABEL}`}>¿Sobre cuánto están las notas?</legend>
          <div className="flex flex-wrap gap-6">
            {IMPORT_SCALES.map((scale) => (
              <Radio key={scale} label={`Sobre ${scale}`} value={scale} registration={register('scale')} />
            ))}
          </div>
          {errors.scale && <span id={scaleErrorId} className={FIELD_ERROR}>{errors.scale.message}</span>}
        </fieldset>

        {error && <p role="alert" className="text-small font-semibold text-danger">{error}</p>}

        <div className="flex flex-wrap gap-3">
          <Button type="submit" isLoading={isUploading}>Buscar mis títulos</Button>
          <Button variant="ghost" onClick={onDiscard} disabled={isUploading}>Elegir otro archivo</Button>
        </div>
      </form>
    </section>
  );
};

export default ImportColumnsForm;
