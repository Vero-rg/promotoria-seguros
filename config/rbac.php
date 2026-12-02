<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rol de Super Admin
    |--------------------------------------------------------------------------
    |
    | Es el rol protegido del sistema: no se puede eliminar, siempre tiene
    | todos los permisos y es el único que puede crear nuevos permisos.
    |
    */

    'super_admin_slug' => 'super-admin',

    /*
    |--------------------------------------------------------------------------
    | Contraseña temporal del directorio
    |--------------------------------------------------------------------------
    |
    | Se asigna a las cuentas creadas desde el directorio (promotores y
    | agentes). El usuario deberá cambiarla en su primer inicio de sesión.
    |
    */

    'default_password' => env('RBAC_DEFAULT_PASSWORD', 'Promotoria2026*'),

    /*
    |--------------------------------------------------------------------------
    | Roles asignables desde el directorio
    |--------------------------------------------------------------------------
    |
    | El rol Super Admin solo puede asignarlo un Super Admin.
    |
    */

    'directory_role_slugs' => ['administrador', 'promotor', 'agente', 'consulta'],

];
