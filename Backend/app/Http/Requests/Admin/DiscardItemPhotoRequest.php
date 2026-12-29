<?php

namespace App\Http\Requests\Admin;

use App\Catalog\Clients\CommonsClient;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la foto de un destino que descarta un administrador: tiene que ser su portada o una de su galería.
 */
class DiscardItemPhotoRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var Item $item */
        $item = $this->route('item');

        return [
            // Página del archivo en Commons, que es lo que identifica a la foto.
            // Solo las de los destinos la tienen.
            'source_url' => ['required', 'string', 'starts_with:'.CommonsClient::FILE_PAGE_URL, Rule::in([
                ...array_column($item->images ?? [], 'source_url'),
                ...array_column($item->gallery ?? [], 'source_url'),
            ])],
        ];
    }

    public function messages(): array
    {
        return [
            'source_url.*' => 'Esa foto ya no está en la ficha.',
        ];
    }
}
