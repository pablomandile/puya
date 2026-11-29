<?php

return [

    /*
     * Quienes entran con Google y quedan como administradores aprobados desde el
     * primer ingreso. Se normalizan acá porque el email de Google se compara en
     * minúsculas: "Pablo@Gmail.com" y "pablo@gmail.com" son la misma persona.
     */
    'admin_emails' => array_values(array_filter(array_map(
        fn (string $email) => mb_strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

];
