<?php

use App\Models\Permission;
use App\Models\Role;

// Solo lo que cambia respecto a config/permission.php del paquete de Spatie, que se mezcla con este archivo.
return [
    'models' => [
        'permission' => Permission::class,
        'role' => Role::class,
    ],

    // Los identificadores son UUID.
    'column_names' => [
        'role_pivot_key' => 'role_uuid',
        'permission_pivot_key' => 'permission_uuid',
        'model_morph_key' => 'model_uuid',
    ],

    // Kudos solo usa roles. Con `true`, cada comprobación de una policy carga antes los permisos, que están vacíos.
    'register_permission_check_method' => false,
];
