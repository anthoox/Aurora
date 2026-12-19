<?php
namespace App\Filament\Resources\CommercialRules;

use App\Filament\Resources\CommercialRules\Pages\CreateCommercialRule;
use App\Filament\Resources\CommercialRules\Pages\EditCommercialRule;
use App\Filament\Resources\CommercialRules\Pages\ListCommercialRules;
use App\Filament\Resources\CommercialRules\Pages\ViewCommercialRule;
use App\Filament\Resources\CommercialRules\Schemas\CommercialRuleForm;
use App\Filament\Resources\CommercialRules\Schemas\CommercialRuleInfolist;
use App\Filament\Resources\CommercialRules\Tables\CommercialRulesTable;
use App\Models\CommercialRule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CommercialRuleResource extends Resource
{
    protected static ?string $model = CommercialRule::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;
    protected static ?string $navigationLabel = 'Tarifas y promociones';
    protected static string|\UnitEnum|null $navigationGroup = 'Gestión comercial';
    protected static ?int $navigationSort = 30;
    public static function form(Schema $schema): Schema { return CommercialRuleForm::configure($schema); }
    public static function infolist(Schema $schema): Schema { return CommercialRuleInfolist::configure($schema); }
    public static function table(Table $table): Table { return CommercialRulesTable::configure($table); }
    public static function getPages(): array { return ['index'=>ListCommercialRules::route('/'),'create'=>CreateCommercialRule::route('/create'),'view'=>ViewCommercialRule::route('/{record}'),'edit'=>EditCommercialRule::route('/{record}/edit')]; }
}
