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

    /*
     * El binario de rclone. Sin esto se busca en bin/rclone del proyecto y en
     * el PATH. En el hosting no hay gestor de paquetes: es un archivo suelto.
     */
    'rclone_bin' => env('RCLONE_BIN'),

    /*
     * Cuánto se lee del principio de un MP3 de la nube para sacar sus tags y su
     * carátula. Pedir más casi no cuesta (lo que se paga es la ida y vuelta, no
     * los bytes), y con poco las carátulas grandes quedan cortadas: en dharmify
     * una de 748 KB dejó una serie entera sin duración.
     */
    'bytes_cabecera' => (int) env('PUYA_BYTES_CABECERA', 1_500_000),

    /*
     * La clave de las cuentas de ejemplo del manual de uso. Sólo la usa el
     * ManualSeeder, y sólo la pasa scripts/manual/datos.mjs (al azar en cada corrida).
     */
    'manual_clave' => env('MANUAL_CLAVE'),

];
