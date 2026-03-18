<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre_fraccionamiento' => 'required|string',
            'nombre'                 => 'required|string',
            'apellido_paterno'       => 'required|string',
            'apellido_materno'       => 'nullable|string',
            'email'                  => 'required|email|unique:usuarios,email',
            'telefono'               => 'nullable|string',
            'password' => 'required|string',
        ];
    }
}
