<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeedPermisos extends Seeder
{
    public function run(): void
    {
        // Obtener los módulos con sus IDs reales
        $modulos = DB::table('modulos')->pluck('id', 'nombre');
        
        $permisos = [
            ['nombre' => 'Ver usuarios', 'clave' => 'usuarios.ver', 'id_modulo' => $modulos['Usuarios']],
            ['nombre' => 'Crear usuarios', 'clave' => 'usuarios.crear', 'id_modulo' => $modulos['Usuarios']],
            ['nombre' => 'Editar usuarios', 'clave' => 'usuarios.editar', 'id_modulo' => $modulos['Usuarios']],
            ['nombre' => 'Eliminar usuarios', 'clave' => 'usuarios.eliminar', 'id_modulo' => $modulos['Usuarios']],
            
            ['nombre' => 'Ver roles', 'clave' => 'roles.ver', 'id_modulo' => $modulos['Roles']],
            ['nombre' => 'Crear roles', 'clave' => 'roles.crear', 'id_modulo' => $modulos['Roles']],
            ['nombre' => 'Editar roles', 'clave' => 'roles.editar', 'id_modulo' => $modulos['Roles']],
            ['nombre' => 'Eliminar roles', 'clave' => 'roles.eliminar', 'id_modulo' => $modulos['Roles']],
            
            ['nombre' => 'Ver residentes', 'clave' => 'residentes.ver', 'id_modulo' => $modulos['Residentes']],
            ['nombre' => 'Crear residentes', 'clave' => 'residentes.crear', 'id_modulo' => $modulos['Residentes']],
            ['nombre' => 'Editar residentes', 'clave' => 'residentes.editar', 'id_modulo' => $modulos['Residentes']],
            ['nombre' => 'Eliminar residentes', 'clave' => 'residentes.eliminar', 'id_modulo' => $modulos['Residentes']],
            
            ['nombre' => 'Ver avisos', 'clave' => 'avisos.ver', 'id_modulo' => $modulos['Avisos']],
            ['nombre' => 'Crear avisos', 'clave' => 'avisos.crear', 'id_modulo' => $modulos['Avisos']],
            ['nombre' => 'Editar avisos', 'clave' => 'avisos.editar', 'id_modulo' => $modulos['Avisos']],
            
            ['nombre' => 'Ver permisos', 'clave' => 'permisos.ver', 'id_modulo' => $modulos['Permisos']],
            ['nombre' => 'Crear permisos', 'clave' => 'permisos.crear', 'id_modulo' => $modulos['Permisos']],
            ['nombre' => 'Editar permisos', 'clave' => 'permisos.editar', 'id_modulo' => $modulos['Permisos']],
            ['nombre' => 'Eliminar permisos', 'clave' => 'permisos.eliminar', 'id_modulo' => $modulos['Permisos']],
            
            ['nombre' => 'Ver lotes', 'clave' => 'lotes.ver', 'id_modulo' => $modulos['Lotes']],
            ['nombre' => 'Crear lotes', 'clave' => 'lotes.crear', 'id_modulo' => $modulos['Lotes']],
            ['nombre' => 'Editar lotes', 'clave' => 'lotes.editar', 'id_modulo' => $modulos['Lotes']],
            ['nombre' => 'Eliminar lotes', 'clave' => 'lotes.eliminar', 'id_modulo' => $modulos['Lotes']],
            
            ['nombre' => 'Ver reportes', 'clave' => 'reportes.ver', 'id_modulo' => $modulos['Reportes']],
            ['nombre' => 'Crear reportes', 'clave' => 'reportes.crear', 'id_modulo' => $modulos['Reportes']],
            ['nombre' => 'Cerrar reportes', 'clave' => 'reportes.cerrar', 'id_modulo' => $modulos['Reportes']],
            
            ['nombre' => 'Ver seguimiento', 'clave' => 'seguimiento.ver', 'id_modulo' => $modulos['Seguimiento']],
            ['nombre' => 'Crear seguimiento', 'clave' => 'seguimiento.crear', 'id_modulo' => $modulos['Seguimiento']],
            
            ['nombre' => 'Ver pagos', 'clave' => 'pagos.ver', 'id_modulo' => $modulos['Pagos']],
            ['nombre' => 'Crear pagos', 'clave' => 'pagos.crear', 'id_modulo' => $modulos['Pagos']],
            ['nombre' => 'Editar pagos', 'clave' => 'pagos.editar', 'id_modulo' => $modulos['Pagos']],
            
            ['nombre' => 'Ver conceptos', 'clave' => 'conceptos.ver', 'id_modulo' => $modulos['Conceptos de pago']],
            ['nombre' => 'Crear conceptos', 'clave' => 'conceptos.crear', 'id_modulo' => $modulos['Conceptos de pago']],
            ['nombre' => 'Editar conceptos', 'clave' => 'conceptos.editar', 'id_modulo' => $modulos['Conceptos de pago']],
            
            ['nombre' => 'Ver cargos', 'clave' => 'cargos.ver', 'id_modulo' => $modulos['Cargos']],
            ['nombre' => 'Crear cargos', 'clave' => 'cargos.crear', 'id_modulo' => $modulos['Cargos']],
            ['nombre' => 'Editar cargos', 'clave' => 'cargos.editar', 'id_modulo' => $modulos['Cargos']],
        ];
        
        foreach ($permisos as $permiso) {
            // Conservar los permisos existentes e insertar solo los faltantes.
            if (DB::table('permisos')->where('clave', $permiso['clave'])->exists()) {
                continue;
            }

            DB::table('permisos')->insert([
                'nombre' => $permiso['nombre'],
                'clave' => $permiso['clave'],
                'id_modulo' => $permiso['id_modulo'],
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}