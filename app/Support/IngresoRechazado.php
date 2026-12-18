<?php

namespace App\Support;

use RuntimeException;

/**
 * Un ingreso que se rechaza a propósito, con un motivo que sí se le puede
 * mostrar a la persona (a diferencia de los errores de Socialite).
 */
class IngresoRechazado extends RuntimeException {}
