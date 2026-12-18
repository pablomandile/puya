@php
    use App\Scripts\ScriptEnTexto;

    $lineas = $script->bloques->flatMap->lineas;
    $total = (int) $lineas->sum('duracion_seg');
    $temas = (int) $script->bloques->sum(fn ($b) => $b->temas());
@endphp
<!DOCTYPE html>
{{--
    El script en PDF (dompdf). CSS sencillo a propósito: dompdf entiende tablas
    y bloques, no flex ni grid. La fuente es DejaVu Sans, por los acentos.
--}}
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $script->nombre }}</title>
    <style>
        @page { margin: 22mm 18mm 20mm 18mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1c1c1e; line-height: 1.35; }

        .cabecera { width: 100%; border-bottom: 2px solid #1F1530; padding-bottom: 8px; margin-bottom: 14px; }
        .cabecera td { vertical-align: middle; }
        .logo { width: 46px; height: 46px; }
        h1 { font-size: 18pt; margin: 0; color: #1F1530; }
        .datos { color: #6b6b70; font-size: 8.5pt; margin-top: 2px; }

        .notas { background: #f6f3f9; border-left: 3px solid #D9558C; padding: 8px 10px; margin: 0 0 14px; white-space: pre-wrap; }
        .notas .titulo { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .06em; color: #8a6b8f; margin-bottom: 3px; font-weight: bold; }

        h2 { font-size: 12pt; color: #1F1530; margin: 16px 0 4px; padding-bottom: 3px; border-bottom: 1px solid #d9d2e0; }
        h2 .sub { font-size: 8.5pt; color: #6b6b70; font-weight: normal; }

        table.temas { width: 100%; border-collapse: collapse; }
        table.temas th { text-align: left; font-size: 7.5pt; text-transform: uppercase; letter-spacing: .04em; color: #6b6b70; padding: 3px 4px; border-bottom: 1px solid #e4e0e8; }
        table.temas td { padding: 4px 4px; vertical-align: top; border-bottom: 1px solid #f0edf3; }
        .num { width: 22px; text-align: right; color: #6b6b70; }
        .dur { width: 44px; text-align: right; white-space: nowrap; }
        .quien { color: #55555a; font-size: 8.5pt; }
        .comentario { font-style: italic; color: #7a3a5c; font-size: 9pt; margin-top: 2px; white-space: pre-wrap; }
        tr.subtotal td { border-bottom: 0; text-align: right; font-size: 8.5pt; color: #6b6b70; padding-top: 5px; }
        tr { page-break-inside: avoid; }
        tr.pausa td { color: #8a6b8f; font-style: italic; text-align: center; background: #faf8fc; }
        tr.pausa td.dur { text-align: right; }

        .total { margin-top: 16px; text-align: right; font-weight: bold; color: #1F1530; }
        .vacio { color: #8a8a8f; font-style: italic; }
    </style>
</head>
<body>
    <table class="cabecera">
        <tr>
            <td style="width: 56px"><img class="logo" src="{{ $logo }}" alt=""></td>
            <td>
                <h1>{{ $script->nombre }}</h1>
                <div class="datos">
                    Armado por {{ $script->user->name }} · {{ $script->updated_at?->format('d/m/Y') }}
                    · {{ $temas }} {{ $temas === 1 ? 'tema' : 'temas' }}
                    · {{ ScriptEnTexto::duracion($total) }}
                </div>
            </td>
        </tr>
    </table>

    @if (filled($script->notas_inicio))
        <div class="notas"><div class="titulo">Notas</div>{{ trim($script->notas_inicio) }}</div>
    @endif

    @forelse ($script->bloques as $bloque)
        <h2>
            {{ $bloque->titulo }}
            <span class="sub">· {{ $bloque->temas() }} {{ $bloque->temas() === 1 ? 'tema' : 'temas' }}</span>
        </h2>
        <table class="temas">
            <thead>
                <tr><th class="num">#</th><th>Tema</th><th class="dur">Duración</th></tr>
            </thead>
            <tbody>
                @php($numeros = $bloque->numeros())
                @foreach ($bloque->lineas as $linea)
                    @if ($linea->es_pausa)
                        <tr class="pausa">
                            <td></td>
                            <td>
                                — Pausa {{ ScriptEnTexto::duracion($linea->duracion_seg) }} —
                                @if (filled($linea->comentario))
                                    <div class="comentario">{{ trim($linea->comentario) }}</div>
                                @endif
                            </td>
                            <td class="dur">{{ ScriptEnTexto::duracion($linea->duracion_seg) }}</td>
                        </tr>
                        @continue
                    @endif
                    <tr>
                        <td class="num">{{ $numeros[$linea->id] }}</td>
                        <td>
                            <strong>{{ $linea->titulo }}</strong>
                            @if ($linea->tramo())
                                <span class="quien">({{ $linea->tramo() }})</span>
                            @endif
                            @if ($linea->interprete || $linea->album)
                                <div class="quien">{{ collect([$linea->interprete, $linea->album])->filter()->implode(' · ') }}</div>
                            @endif
                            @if (filled($linea->comentario))
                                <div class="comentario">{{ trim($linea->comentario) }}</div>
                            @endif
                        </td>
                        <td class="dur">{{ ScriptEnTexto::duracion($linea->duracion_seg) }}</td>
                    </tr>
                @endforeach
                <tr class="subtotal">
                    <td colspan="3">Subtotal: {{ ScriptEnTexto::duracion((int) $bloque->lineas->sum('duracion_seg')) }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <p class="vacio">Este script todavía no tiene playlists.</p>
    @endforelse

    @if ($script->bloques->count() > 1)
        <div class="total">Total: {{ ScriptEnTexto::duracion($total) }}</div>
    @endif

    @if (filled($script->notas_fin))
        <div class="notas" style="margin-top: 16px"><div class="titulo">Notas finales</div>{{ trim($script->notas_fin) }}</div>
    @endif
</body>
</html>
