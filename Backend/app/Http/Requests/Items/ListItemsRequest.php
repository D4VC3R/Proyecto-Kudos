<?php

namespace App\Http\Requests\Items;

use App\Models\Category;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Gestiona y valida las peticiones de listado de ítems por parte de usuarios.
 */
class ListItemsRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'category_id' => ['nullable', 'uuid', 'exists:categories,id'],
            'category_slug' => ['nullable', 'string', 'exists:categories,slug'],
            // La búsqueda global y Explorar no envían búsquedas de 1 carácter.
            'search' => ['nullable', 'string', 'min:2', 'max:255'],
            'sort_by' => ['nullable', 'string', 'in:vote_avg,recent,name,random'],
            'sort_order' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            // Excluye los ítems con quality_score por debajo del umbral.
            'discoverable' => ['nullable', 'boolean'],
            // watch_providers[]=8: ítems que están, por suscripción o gratis, en alguna de esas plataformas.
            'watch_providers' => ['nullable', 'array', 'max:'.config('discovery.filters.max_watch_providers')],
            'watch_providers.*' => ['required', 'integer', 'min:1'],
            // filters[genres]=Drama: necesita una categoría y solo admite, con un valor cada uno, sus atributos filtrables.
            'filters' => ['bail', 'nullable', 'array', $this->allowedFilters(...)],
        ];

        foreach (array_keys($this->filterableAttributes()) as $key) {
            // La expresión regular rechaza el carácter nulo y el UTF-8 no válido, que PostgreSQL no admite en un jsonb.
            $rules["filters.{$key}"] = ['sometimes', 'bail', 'required', 'string', 'max:255', 'regex:/^[^\x{0}]+$/u'];
        }

        return $rules;
    }

    /**
     * Filtros por atributo con la forma que tienen en items.attributes: {"genres": ["Drama"], "country": "España"}.
     *
     * @return array<string, string|array<int, string>>
     */
    public function attributeFilters(): array
    {
        $attributes = $this->filterableAttributes();

        return collect($this->validated('filters') ?? [])
            ->map(fn (string $value, string $key) => $attributes[$key]['type'] === 'tags' ? [$value] : $value)
            ->all();
    }

    private function allowedFilters(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === []) {
            return;
        }

        if (! $this->filled('category_id') && ! $this->filled('category_slug')) {
            $fail('Para filtrar por atributos hay que indicar la categoría.');

            return;
        }

        // Una categoría que no existe ya da su propio error.
        if ($this->category() === null) {
            return;
        }

        $allowed = $this->filterableAttributes();

        if (array_diff_key($value, $allowed) !== []) {
            $fail($allowed === []
                ? 'Esta categoría no admite filtros.'
                : 'Esta categoría solo admite estos filtros: '.implode(', ', array_keys($allowed)).'.');
        }
    }

    /**
     * @return array<string, array{key: string, label: string, type: string}>
     */
    private function filterableAttributes(): array
    {
        // Sin filtros no hace falta el esquema: el listado se ahorra la consulta.
        return $this->filled('filters') ? ($this->category()?->filterableAttributes() ?? []) : [];
    }

    private function category(): ?Category
    {
        return once(function () {
            if ($this->filled('category_id')) {
                $id = $this->input('category_id');

                // rules() llega aquí antes de validar, y PostgreSQL da un error si el valor no se puede convertir a uuid.
                return Str::isUuid($id) ? Category::find($id) : null;
            }

            $slug = $this->input('category_slug');

            return $this->filled('category_slug') && is_string($slug) ? Category::where('slug', $slug)->first() : null;
        });
    }

    /**
     * Mensajes de validación personalizados para las reglas.
     */
    public function messages(): array
    {
        return [
            'watch_providers.array' => 'Las plataformas deben enviarse como watch_providers[]=id.',
            'watch_providers.max' => 'No se pueden pedir más de :max plataformas.',
            'watch_providers.*' => 'Alguna de las plataformas no es válida.',
            'filters.array' => 'Los filtros deben enviarse como filters[clave]=valor.',
            'filters.*.required' => 'El filtro no puede estar vacío.',
            'filters.*.string' => 'Cada filtro admite un solo valor, de texto.',
            'filters.*.max' => 'El filtro no puede superar los 255 caracteres.',
            'filters.*.regex' => 'El filtro contiene caracteres no válidos.',
        ];
    }
}
