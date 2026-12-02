<?php

namespace App\Http\Requests;

use App\Models\Agent;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'promoter_id' => 'nullable|exists:promoters,id',
            'name' => 'sometimes|required|string|max:255',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'is_active' => 'boolean',
            'cedular_tax_enabled' => 'boolean',
            'system_access' => 'boolean',
            'reset_password' => 'boolean',
            'email' => [
                'nullable', 'email', 'max:255',
                Rule::requiredIf(fn () => $this->boolean('system_access')),
                Rule::unique('users', 'email')->ignore($this->accountId()),
            ],
            'role_id' => [
                'nullable', 'integer', 'exists:roles,id',
                Rule::requiredIf(fn () => $this->boolean('system_access')),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! $value || $this->user()?->isSuperAdmin()) {
                        return;
                    }

                    $isSuperAdminRole = Role::query()
                        ->whereKey($value)
                        ->where('slug', config('rbac.super_admin_slug'))
                        ->exists();

                    if ($isSuperAdminRole) {
                        $fail('Solo un Super Admin puede asignar el rol Super Admin.');
                    }
                },
            ],
        ];
    }

    /**
     * Usuario vinculado al agente que se está editando (para ignorar su correo).
     */
    private function accountId(): ?int
    {
        $agent = $this->route('agent');

        if (! $agent instanceof Agent) {
            return null;
        }

        return $agent->user?->id;
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'image' => 'El campo :attribute debe ser una imagen.',
            'mimes' => 'El campo :attribute debe ser una imagen JPG, PNG o WebP.',
            'name.max' => 'El campo :attribute no debe tener más de :max caracteres.',
            'photo.max' => 'El campo :attribute no debe superar los :max kilobytes.',
            'exists' => 'El :attribute seleccionado es inválido.',
            'email.required' => 'El correo es obligatorio para crear el acceso al sistema.',
            'email.email' => 'El correo no tiene un formato válido.',
            'email.unique' => 'Ese correo ya tiene una cuenta de acceso.',
            'role_id.required' => 'Selecciona un rol para el acceso al sistema.',
            'role_id.exists' => 'El rol seleccionado no existe.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'promoter_id' => 'promotor',
            'name' => 'nombre',
            'photo' => 'foto de perfil',
            'is_active' => 'estado de la cuenta',
            'cedular_tax_enabled' => 'impuesto cedular',
            'email' => 'correo de acceso',
            'role_id' => 'rol',
            'system_access' => 'acceso al sistema',
        ];
    }
}
