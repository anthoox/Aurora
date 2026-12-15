<?php

namespace App\Filament\Resources\Services\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Placeholder;
use App\Services\BookingPriceCalculator;

class ServiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre del Servicio')
                    ->required()
                    ->maxLength(255),

                Textarea::make('description')
                    ->label('Descripción')
                    ->rows(3),

                Select::make('pricing_mode')->label('Modalidad de tarificación')->options([
                    'per_participant' => 'Por participante', 'fixed_booking' => 'Precio fijo por reserva', 'tiered' => 'Por tramos',
                ])->default('per_participant')->required()->live(),
                TextInput::make('price')->label('Precio base')->numeric()->minValue(0)->prefix('€')->required(),
                TextInput::make('simulation_participants')->label('Participantes para simular')->numeric()->integer()->minValue(1)->default(1)->live(),
                Placeholder::make('price_simulation')->label('Simulación')->content(function (Get $get): string {
                    if (! filled($get('simulation_participants')) || ! filled($get('price')) || ! filled($get('pricing_mode'))) return 'Completa precio, modalidad y participantes.';
                    try {
                        $result = app(BookingPriceCalculator::class)->calculateDraft([
                            'price' => $get('price'), 'pricing_mode' => $get('pricing_mode'), 'pricingTiers' => $get('pricingTiers') ?? [],
                        ], (int) $get('simulation_participants'));
                        $tier = $result['tier'] ? ($result['tier']->type === 'fixed_group' ? 'Precio fijo de grupo' : 'Descuento del '.$result['tier']->amount.'%') : 'Sin tramo';
                        return "Base: {$result['base_amount']} € · Modalidad: {$result['mode']} · Tramo: {$tier} · Total: {$result['total_amount']} €";
                    } catch (\Throwable) { return 'Completa una configuración económica válida para simular.'; }
                })->columnSpanFull(),
                Repeater::make('pricingTiers')->label('Tramos')->relationship()->visible(fn ($get): bool => $get('pricing_mode') === 'tiered')->schema([
                    TextInput::make('min_participants')->label('Mínimo')->integer()->minValue(1)->required(),
                    TextInput::make('max_participants')->label('Máximo')->integer()->minValue(1),
                    Select::make('type')->label('Tipo')->options(['fixed_group' => 'Precio fijo de grupo', 'percentage_discount' => 'Descuento porcentual'])->required()->live(),
                    TextInput::make('amount')->label('Importe / porcentaje')->numeric()->minValue(0)->required(),
                ])->columns(4)->addActionLabel('Añadir tramo'),

                // TextInput::make('price')
                //     ->label('Precio')
                //     ->numeric()
                //     ->prefix('€'), // O el símbolo de tu moneda
            ]);
    }
}
