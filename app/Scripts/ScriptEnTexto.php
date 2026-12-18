<?php

namespace App\Scripts;

use App\Models\Script;
use App\Models\ScriptBloque;
use App\Models\ScriptLinea;

/**
 * El script como archivo de texto: lo mismo que el PDF, para pegar en un mail
 * o abrir en cualquier lado.
 */
class ScriptEnTexto
{
    public static function de(Script $script): string
    {
        $script->loadMissing(['user', 'bloques.lineas']);

        $lineas = $script->bloques->flatMap(fn (ScriptBloque $b) => $b->lineas);
        $total = (int) $lineas->sum('duracion_seg');
        $temas = (int) $script->bloques->sum(fn (ScriptBloque $b) => $b->temas());

        $texto = [
            mb_strtoupper($script->nombre),
            'Armado por '.$script->user->name.' · '.$script->updated_at?->format('d/m/Y')
                .' · '.$temas.' '.($temas === 1 ? 'tema' : 'temas')
                .' · '.self::duracion($total),
            '',
        ];

        if (filled($script->notas_inicio)) {
            array_push($texto, 'NOTAS', trim($script->notas_inicio), '');
        }

        foreach ($script->bloques as $bloque) {
            $n = $bloque->temas();
            $numeros = $bloque->numeros();
            $texto[] = '== '.$bloque->titulo.' ('.$n.' '.($n === 1 ? 'tema' : 'temas').' · '
                .self::duracion((int) $bloque->lineas->sum('duracion_seg')).') ==';

            foreach ($bloque->lineas as $linea) {
                $texto[] = $linea->es_pausa
                    ? '     — Pausa '.self::duracion($linea->duracion_seg).' —'
                    : self::linea($linea, $numeros[$linea->id]);

                if (filled($linea->comentario)) {
                    foreach (preg_split('/\R/u', trim((string) $linea->comentario)) ?: [] as $renglon) {
                        $texto[] = '      > '.$renglon;
                    }
                }
            }

            $texto[] = '';
        }

        if (filled($script->notas_fin)) {
            array_push($texto, 'NOTAS FINALES', trim($script->notas_fin), '');
        }

        return implode("\n", $texto);
    }

    private static function linea(ScriptLinea $linea, int $numero): string
    {
        $quien = collect([$linea->interprete, $linea->album])->filter()->implode(' · ');

        $tramo = $linea->tramo();

        return sprintf('%3d. %s%s%s  [%s]', $numero, $linea->titulo, $tramo !== null ? " ({$tramo})" : '', $quien !== '' ? ' — '.$quien : '', self::duracion($linea->duracion_seg));
    }

    /** 205 → «3:25»; 3725 → «1:02:05». */
    public static function duracion(?int $segundos): string
    {
        if ($segundos === null) {
            return '–:––';
        }

        $h = intdiv($segundos, 3600);
        $m = intdiv($segundos % 3600, 60);
        $s = str_pad((string) ($segundos % 60), 2, '0', STR_PAD_LEFT);

        return $h > 0 ? sprintf('%d:%02d:%s', $h, $m, $s) : "{$m}:{$s}";
    }
}
