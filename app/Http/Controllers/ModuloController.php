<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Modulo;

class ModuloController extends Controller
{
    public function index()
    {
        // Lógica para listar módulos
        $modulos = Modulo::all();
        return response()->json($modulos);
    }

    public function store(Request $request)
    {
        // Lógica para crear un nuevo módulo
    }

    public function show($id)
    {
        // Lógica para mostrar un módulo específico
    }

    public function update(Request $request, $id)
    {
        // Lógica para actualizar un módulo existente
    }

    public function destroy($id)
    {
        // Lógica para eliminar un módulo
    }
}
