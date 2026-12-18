<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy
    |--------------------------------------------------------------------------
    |
    | enforce: el navegador bloquea lo que no esté permitido (recomendado).
    | report:  solo avisa en la consola del navegador, no bloquea nada. Útil
    |          para probar un cambio de CDN antes de activarlo.
    | off:     no se manda el header.
    |
    */

    'csp' => env('CSP_MODO', 'enforce'),

    // Orígenes externos que usa el sitio, por tipo de recurso
    'csp_origenes' => [
        'script' => [
            'https://cdn.jsdelivr.net',        // Bootstrap y Chart.js
            'https://use.fontawesome.com',     // íconos
        ],
        'style' => [
            'https://fonts.googleapis.com',
        ],
        'font' => [
            'https://fonts.gstatic.com',
        ],
        'img' => [
            'https://res.cloudinary.com',      // imágenes subidas desde el admin
            'https://cdn-icons-png.flaticon.com',
        ],
        'frame' => [
            'https://www.google.com',          // mapa embebido
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Destino del formulario de contacto
    |--------------------------------------------------------------------------
    */

    'mail_contacto' => env('MAIL_CONTACTO', 'cisneconsultorios@gmail.com'),

    /*
    |--------------------------------------------------------------------------
    | Proxies de confianza
    |--------------------------------------------------------------------------
    |
    | IPs o rangos (CIDR) separados por coma de los proxies/CDN que están
    | delante del sitio. Vacío = no confiar en ninguno (la IP de la conexión
    | es la del visitante). Ver /admin/diagnostico-ip para decidir.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', ''),

    /*
    |--------------------------------------------------------------------------
    | Verificación en dos pasos del admin
    |--------------------------------------------------------------------------
    |
    | true: sin 2FA activo no se puede usar el panel; se pide configurarlo
    | en /admin/seguridad. Si alguien pierde el celular y los códigos de
    | recuperación: php artisan admin:desactivar-2fa email@ejemplo.com
    |
    */

    'admin_2fa_obligatorio' => (bool) env('ADMIN_2FA_OBLIGATORIO', true),

];
