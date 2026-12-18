@props(['archivo', 'pie' => null, 'movil' => false])
{{--
    Una captura del manual (public/manual-de-uso/capturas). Si todavía no se generó
    (npm run manual:capturas), no se muestra nada: el texto se sostiene solo.

    El ancho y el alto reservan su lugar, para que los saltos del índice no se
    corran al cargar. Las del celular van más angostas.
--}}
@php($ruta = "manual-de-uso/capturas/{$archivo}.jpg")
@if (is_file(public_path($ruta)))
    @php([$ancho, $alto] = getimagesize(public_path($ruta)))
    <figure @class(['movil' => $movil])>
        <img src="{{ \App\Http\Controllers\ManualController::urlVersionada($ruta) }}" alt="{{ $pie ?? '' }}"
            width="{{ $ancho }}" height="{{ $alto }}" loading="lazy" decoding="async">
        @if ($pie)
            <figcaption>{{ $pie }}</figcaption>
        @endif
    </figure>
@endif
