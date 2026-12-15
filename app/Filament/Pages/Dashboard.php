<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Inicio';

    protected static ?string $navigationLabel = 'Inicio';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    public function getColumns(): int | array
    {
        return [
            'default' => 1,
            'xl' => 3,
        ];
    }
}
