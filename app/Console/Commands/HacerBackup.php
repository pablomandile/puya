<?php

namespace App\Console\Commands;

use App\Backups\Backups;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('puya:backup')]
#[Description('Hace ahora un backup de playlists, carpetas, grupos y scripts')]
class HacerBackup extends Command
{
    public function handle(Backups $backups): int
    {
        $archivo = $backups->hacer(Backups::MANUAL);
        $this->info("Listo: storage/app/private/backups/{$archivo}");

        return self::SUCCESS;
    }
}
