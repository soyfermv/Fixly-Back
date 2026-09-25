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
            'acepta_terminos' => 'required|accepted',
            'acepta_privacidad' => 'required|accepted',
            'terminos_version' => ['required', \Illuminate\Validation\Rule::in([config('legal.terminos_version')])],
            'privacidad_version' => ['required', \Illuminate\Validation\Rule::in([config('legal.privacidad_version')])],
        ];
    }
}
