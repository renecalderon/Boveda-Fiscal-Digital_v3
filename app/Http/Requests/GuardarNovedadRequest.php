<?php

namespace App\Http\Requests;

use App\Enums\ImportanciaNovedad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Mews\Purifier\Facades\Purifier;

/**
 * Alta y edición de una novedad.
 *
 * El contenido enriquecido se limpia antes de validarse, con el perfil
 * `novedades` de config/purifier.php: lo que llegue al modelo ya pasó por la
 * lista blanca, así que no depende de que el controlador se acuerde de
 * sanearlo. Si el HTML entero era ejecutable, queda vacío y la regla
 * `required` lo rechaza.
 */
class GuardarNovedadRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La autorización la resuelve el middleware de permisos de la ruta.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contenido' => $this->filled('contenido')
                ? Purifier::clean($this->input('contenido'), 'novedades')
                : null,
            'activo'    => $this->boolean('activo'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'titulo'      => ['required', 'string', 'max:255'],
            'resumen'     => ['nullable', 'string', 'max:500'],
            'contenido'   => ['required', 'string'],
            'importancia' => ['required', Rule::in(array_keys(ImportanciaNovedad::opciones()))],
            'modulo'      => ['nullable', 'string', 'max:100'],
            'version'     => ['nullable', 'string', 'max:30'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin'   => ['nullable', 'date', 'after:fecha_inicio'],
            'activo'      => ['boolean'],

            // Segmentación. Ambas vacías significa "para todos".
            'roles'       => ['nullable', 'array'],
            'roles.*'     => ['string', 'exists:roles,name'],
            'usuarios'    => ['nullable', 'array'],
            'usuarios.*'  => ['integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contenido.required' => 'El contenido no puede quedar vacío. Si escribiste algo, revisa que no sea sólo formato o contenido no permitido.',
            'fecha_fin.after'    => 'La fecha de fin debe ser posterior a la de inicio.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'fecha_inicio' => 'fecha de inicio',
            'fecha_fin'    => 'fecha de fin',
        ];
    }

    /**
     * Los campos del modelo, ya limpios. La segmentación se guarda como NULL
     * cuando viene vacía, que es como el scope entiende "para todos".
     *
     * @return array<string, mixed>
     */
    public function datosNovedad(): array
    {
        $datos = $this->safe()->only([
            'titulo', 'resumen', 'contenido', 'importancia',
            'modulo', 'version', 'fecha_inicio', 'fecha_fin', 'activo',
        ]);

        $datos['roles']    = $this->filled('roles') ? array_values($this->input('roles')) : null;
        $datos['usuarios'] = $this->filled('usuarios')
            ? array_map('intval', array_values($this->input('usuarios')))
            : null;

        return $datos;
    }
}
