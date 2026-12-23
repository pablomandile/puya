<?php

use App\Backups\Backups;
use Illuminate\Support\Facades\Schedule;

/*
 * El backup automático de playlists, carpetas, grupos y scripts. Se fija una
 * vez por día si ya pasaron los días programados (Admin → Backups); a las
 * 04:23 de Argentina. Con call() y no command(): en el hosting, lanzar otro
 * PHP a veces lo rechaza el límite de procesos y la tarea no arranca.
 */
Schedule::call(fn () => app(Backups::class)->siCorresponde())
    ->name('backups')
    ->dailyAt('07:23')
    ->withoutOverlapping();
