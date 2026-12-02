<?php

namespace App\Http\Requests\Inventario;

use App\DAO\Contracts\ProductoDAO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** No incluye stock ni imagen_url: el stock se cambia aparte y la URL la genera ProductoDAO. */
class GuardarProductoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => Str::squish($this->input('nombre'))]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'id_categoria' => ['required', 'bail', 'integer', 'between:1,2147483647', 'exists:categoria,id_categoria'],
            'nombre' => ['required', 'string', 'max:80'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'precio' => ['required', 'bail', 'regex:/^\d{1,9}(\.\d{1,2})?$/D', 'numeric', 'between:0.01,9999.99'],
            'disponible' => ['required', 'boolean'],
            'permite_azucar' => ['required', 'boolean'],
            'permite_leche' => ['required', 'boolean'],
            'permite_adiciones' => ['required', 'boolean'],
            // mimetypes revisa el contenido del archivo, no el nombre ni el tipo que envía el navegador.
            'imagen' => [
                'nullable', 'bail', 'file', 'max:1024',
                'mimetypes:'.implode(',', ProductoDAO::MIMES_IMAGEN),
                'dimensions:max_width=3000,max_height=3000',
            ],
            'quitar_imagen' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'precio.regex' => 'El precio debe ser un número con 2 decimales como máximo, por ejemplo 8.50.',
            'imagen.mimetypes' => 'La imagen debe ser JPG, PNG o WebP.',
            'imagen.dimensions' => 'La imagen no puede medir más de 3000 x 3000 píxeles.',
        ];
    }
}
