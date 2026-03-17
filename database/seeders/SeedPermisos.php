<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeedPermisos extends Seeder
{
    public function run(): void
    {
        DB::table('permisos')->insert([
            // Usuarios
            ['nombre' => 'Ver usuarios',    'clave' => 'usuarios.ver',    'modulo' => 'usuarios', 'activo' => true],
            ['nombre' => 'Crear usuarios',  'clave' => 'usuarios.crear',  'modulo' => 'usuarios', 'activo' => true],
            ['nombre' => 'Editar usuarios', 'clave' => 'usuarios.editar', 'modulo' => 'usuarios', 'activo' => true],
            ['nombre' => 'Eliminar usuarios','clave' => 'usuarios.eliminar','modulo' => 'usuarios','activo' => true],

            // Lotes
            ['nombre' => 'Ver lotes',    'clave' => 'lotes.ver',    'modulo' => 'lotes', 'activo' => true],
            ['nombre' => 'Crear lotes',  'clave' => 'lotes.crear',  'modulo' => 'lotes', 'activo' => true],
            ['nombre' => 'Editar lotes', 'clave' => 'lotes.editar', 'modulo' => 'lotes', 'activo' => true],
            ['nombre' => 'Eliminar lotes','clave' => 'lotes.eliminar','modulo' => 'lotes','activo' => true],

            // Pagos
            ['nombre' => 'Ver pagos',    'clave' => 'pagos.ver',    'modulo' => 'pagos', 'activo' => true],
            ['nombre' => 'Crear pagos',  'clave' => 'pagos.crear',  'modulo' => 'pagos', 'activo' => true],
            ['nombre' => 'Editar pagos', 'clave' => 'pagos.editar', 'modulo' => 'pagos', 'activo' => true],

            // Reportes
            ['nombre' => 'Ver reportes',    'clave' => 'reportes.ver',    'modulo' => 'reportes', 'activo' => true],
            ['nombre' => 'Crear reportes',  'clave' => 'reportes.crear',  'modulo' => 'reportes', 'activo' => true],
            ['nombre' => 'Cerrar reportes', 'clave' => 'reportes.cerrar', 'modulo' => 'reportes', 'activo' => true],

            // Avisos
            ['nombre' => 'Ver avisos',   'clave' => 'avisos.ver',   'modulo' => 'avisos', 'activo' => true],
            ['nombre' => 'Crear avisos', 'clave' => 'avisos.crear', 'modulo' => 'avisos', 'activo' => true],
        ]);
    }
}