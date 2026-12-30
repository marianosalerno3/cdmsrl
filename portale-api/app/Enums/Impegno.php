<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Impegno: string implements HasLabel
{
    case Locale = 'locale';
    case InAttesa = 'in_attesa';
    case WinMino = 'winmino';
    case Liberato = 'liberato';

    public function getLabel(): string
    {
        return match ($this) {
            self::Locale => 'Da registrare',
            self::InAttesa => 'In attesa di import',
            self::WinMino => 'Gestito da WinMino',
            self::Liberato => 'Liberato',
        };
    }
}
