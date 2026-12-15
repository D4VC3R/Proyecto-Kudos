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
    public function authorize(): bool
    {
        return true;
    }

    /** Define las reglas de validación para listar los ítems.
     * - El campo 'category_id' es opcional, pero si se proporciona, debe ser un UUID que exista en la columna 'id' de la tabla 'categories'.
     * - El campo 'category_slug' es opcional, pero si se proporciona, debe ser una cadena que exista en la columna 'slug' de la tabla 'categories'.
     * - El campo 'search' es opcional, pero si se proporciona, debe ser una cadena de entre 2 y 255 caracteres (la búsqueda global y Explorar no envían búsquedas de 1 carácter).
     * - El campo 'sort_by' es opcional, pero si se proporciona, debe ser una cadena que coincida con uno de los valores permitidos: 'vote_avg', 'recent', 'name', o 'random'.
     * - El campo 'sort_order' es opcional, pero si se proporciona, debe ser una cadena que coincida con uno de los valores permitidos: 'asc' o 'desc'.
     * - El campo 'per_page' es opcional, pero si se proporciona, debe ser un entero entre 1 y 100.
     * - El campo 'discoverable' es opcional; si es verdadero, excluye los ítems con quality_score por debajo del umbral.
     * - El campo 'filters' es opcional (filters[genres]=Drama): necesita una categoría y solo admite, con un valor cada uno, sus atributos filtrables.
     */
    public function rules(): array
    {
        $rules = [
            'category_id' => ['nullable', 'uuid', 'exists:categories,id'],
            'category_slug' => ['nullable', 'string', 'exists:categories,slug'],
            'search' => ['nullable', 'string', 'min:2', 'max:255'],
            'sort_by' => ['nullable', 'string', 'in:vote_avg,recent,name,random'],
            'sort_order' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'discoverable' => ['nullable', 'boolean'],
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
            'category_id.uuid' => 'El campo categoría debe ser un identificador válido.',
            'category_id.exists' => 'El categoría seleccionado no es válido o no existe.',
            'category_slug.string' => 'El campo categoría debe ser texto.',
            'category_slug.exists' => 'El categoría seleccionado no es válido o no existe.',
            'search.string' => 'El campo búsqueda debe ser texto.',
            'search.min' => 'La búsqueda debe tener al menos 2 caracteres.',
            'search.max' => 'El campo búsqueda no puede superar los 255 caracteres/elementos.',
            'sort_by.string' => 'El campo ordenar por debe ser texto.',
            'sort_by.in' => 'El valor seleccionado para ordenar por no es válido.',
            'sort_order.string' => 'El campo dirección de orden debe ser texto.',
            'sort_order.in' => 'El valor seleccionado para dirección de orden no es válido.',
            'per_page.integer' => 'El campo resultados por página debe ser un número entero.',
            'per_page.min' => 'El campo resultados por página debe tener al menos 1 caracteres/elementos.',
            'per_page.max' => 'El campo resultados por página no puede superar los 100 caracteres/elementos.',
            'discoverable.boolean' => 'El campo descubrible debe ser verdadero o falso.',
            'filters.array' => 'Los filtros deben enviarse como filters[clave]=valor.',
            'filters.*.required' => 'El filtro no puede estar vacío.',
            'filters.*.string' => 'Cada filtro admite un solo valor, de texto.',
            'filters.*.max' => 'El filtro no puede superar los 255 caracteres.',
            'filters.*.regex' => 'El filtro contiene caracteres no válidos.',
        ];
    }
}
