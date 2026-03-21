<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeedPermisos extends Seeder
{
    public function run(): void
    {
        DB::table('permisos')->insert([
            // Usuarios (id_modulo: 1)
            ['nombre' => 'Ver usuarios',     'clave' => 'usuarios.ver',     'id_modulo' => 1, 'activo' => true],
            ['nombre' => 'Crear usuarios',   'clave' => 'usuarios.crear',   'id_modulo' => 1, 'activo' => true],
            ['nombre' => 'Editar usuarios',  'clave' => 'usuarios.editar',  'id_modulo' => 1, 'activo' => true],
            ['nombre' => 'Eliminar usuarios','clave' => 'usuarios.eliminar','id_modulo' => 1, 'activo' => true],

            // Roles (id_modulo: 2)
            ['nombre' => 'Ver roles',     'clave' => 'roles.ver',     'id_modulo' => 2, 'activo' => true],
            ['nombre' => 'Crear roles',   'clave' => 'roles.crear',   'id_modulo' => 2, 'activo' => true],
            ['nombre' => 'Editar roles',  'clave' => 'roles.editar',  'id_modulo' => 2, 'activo' => true],
            ['nombre' => 'Eliminar roles','clave' => 'roles.eliminar','id_modulo' => 2, 'activo' => true],

            // Residentes (id_modulo: 5)
            ['nombre' => 'Ver residentes',     'clave' => 'residentes.ver',     'id_modulo' => 5, 'activo' => true],
            ['nombre' => 'Crear residentes',   'clave' => 'residentes.crear',   'id_modulo' => 5, 'activo' => true],
            ['nombre' => 'Editar residentes',  'clave' => 'residentes.editar',  'id_modulo' => 5, 'activo' => true],
            ['nombre' => 'Eliminar residentes','clave' => 'residentes.eliminar','id_modulo' => 5, 'activo' => true],

            // Avisos (id_modulo: 7)
            ['nombre' => 'Ver avisos',   'clave' => 'avisos.ver',   'id_modulo' => 7, 'activo' => true],
            ['nombre' => 'Crear avisos', 'clave' => 'avisos.crear', 'id_modulo' => 7, 'activo' => true],
            ['nombre' => 'Editar avisos','clave' => 'avisos.editar','id_modulo' => 7, 'activo' => true],

            // Permisos (id_modulo: 8)
            ['nombre' => 'Ver permisos',     'clave' => 'permisos.ver',     'id_modulo' => 8, 'activo' => true],
            ['nombre' => 'Crear permisos',   'clave' => 'permisos.crear',   'id_modulo' => 8, 'activo' => true],
            ['nombre' => 'Editar permisos',  'clave' => 'permisos.editar',  'id_modulo' => 8, 'activo' => true],
            ['nombre' => 'Eliminar permisos','clave' => 'permisos.eliminar','id_modulo' => 8, 'activo' => true],

            // Lotes (id_modulo: 10)
            ['nombre' => 'Ver lotes',     'clave' => 'lotes.ver',     'id_modulo' => 10, 'activo' => true],
            ['nombre' => 'Crear lotes',   'clave' => 'lotes.crear',   'id_modulo' => 10, 'activo' => true],
            ['nombre' => 'Editar lotes',  'clave' => 'lotes.editar',  'id_modulo' => 10, 'activo' => true],
            ['nombre' => 'Eliminar lotes','clave' => 'lotes.eliminar','id_modulo' => 10, 'activo' => true],

            // Reportes (id_modulo: 11)
            ['nombre' => 'Ver reportes',    'clave' => 'reportes.ver',    'id_modulo' => 11, 'activo' => true],
            ['nombre' => 'Crear reportes',  'clave' => 'reportes.crear',  'id_modulo' => 11, 'activo' => true],
            ['nombre' => 'Cerrar reportes', 'clave' => 'reportes.cerrar', 'id_modulo' => 11, 'activo' => true],

            // Seguimiento (id_modulo: 12)
            ['nombre' => 'Ver seguimiento',   'clave' => 'seguimiento.ver',   'id_modulo' => 12, 'activo' => true],
            ['nombre' => 'Crear seguimiento', 'clave' => 'seguimiento.crear', 'id_modulo' => 12, 'activo' => true],

            // Pagos (id_modulo: 13)
            ['nombre' => 'Ver pagos',    'clave' => 'pagos.ver',    'id_modulo' => 13, 'activo' => true],
            ['nombre' => 'Crear pagos',  'clave' => 'pagos.crear',  'id_modulo' => 13, 'activo' => true],
            ['nombre' => 'Editar pagos', 'clave' => 'pagos.editar', 'id_modulo' => 13, 'activo' => true],

            // Conceptos de pago (id_modulo: 14)
            ['nombre' => 'Ver conceptos',    'clave' => 'conceptos.ver',    'id_modulo' => 14, 'activo' => true],
            ['nombre' => 'Crear conceptos',  'clave' => 'conceptos.crear',  'id_modulo' => 14, 'activo' => true],
            ['nombre' => 'Editar conceptos', 'clave' => 'conceptos.editar', 'id_modulo' => 14, 'activo' => true],

            // Cargos (id_modulo: 15)
            ['nombre' => 'Ver cargos',    'clave' => 'cargos.ver',    'id_modulo' => 15, 'activo' => true],
            ['nombre' => 'Crear cargos',  'clave' => 'cargos.crear',  'id_modulo' => 15, 'activo' => true],
            ['nombre' => 'Editar cargos', 'clave' => 'cargos.editar', 'id_modulo' => 15, 'activo' => true],
        ]);
    }
}