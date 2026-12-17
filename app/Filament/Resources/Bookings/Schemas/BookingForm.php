<?php

namespace App\Filament\Resources\Bookings\Schemas;

use App\Filament\Schemas\BookingCalendarOverride;
use App\Filament\Schemas\BookingNoticeOverride;
use App\Models\Booking;
use App\Models\Service;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use App\Services\BookingPriceCalculator;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

class BookingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos principales')
                    ->schema([
                        Select::make('customer_id')
                            ->label('Cliente')
                            ->relationship('customer', 'email')
                            ->disabled(fn (string $operation): bool => $operation !== 'create')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('interaction_id')
                            ->label('Lead relacionado')
                            ->relationship('interaction', 'id')
                            ->searchable()
                            ->preload()
                            ->visible(fn ($record) => filled($record?->interaction_id))
                            ->disabled(),

                        Select::make('source_id')
                            ->label('Origen')
                            ->relationship('source', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('service_id', null)),

                        Select::make('service_id')
                            ->live()
                            ->label('Servicio')
                            ->options(function ($get) {
                                $sourceId = $get('source_id');

                                if (! $sourceId) {
                                    return [];
                                }

                                return Service::query()
                                    ->whereHas('sources', function ($query) use ($sourceId) {
                                        $query
                                            ->where('sources.id', $sourceId)
                                            ->where('service_source.is_active', true);
                                    })
                                    ->pluck('name', 'id');
                            })
                            ->searchable()
                            ->preload()
                            ->placeholder('Selecciona primero un origen')
                            ->required(fn ($record) => ! $record),
                        TextInput::make('participants_count')
                            ->label('Participantes')
                            ->numeric()->integer()->minValue(1)
                            ->default(1)
                            ->required(),

                        Select::make('language')
                            ->label('Idioma')
                            ->options([
                                'es' => 'Español',
                                'en' => 'Inglés',
                                'fr' => 'Francés',
                                'de' => 'Alemán',
                                'it' => 'Italiano',
                            ])
                            ->searchable(),

                        Select::make('level')
                            ->label('Nivel')
                            ->options([
                                'beginner' => 'Principiante',
                                'intermediate' => 'Intermedio',
                                'advanced' => 'Avanzado',
                                'professional' => 'Profesional',
                            ])
                            ->searchable(),
                    ])

                    ->columns(2),

                Section::make('Información económica')
                    ->schema([
Placeholder::make('economic_preview')->label('Cálculo automático')->content(function (Get $get, ?Booking $record, string $operation): string {
                            if ($operation === 'edit' && $record?->currentEconomicSnapshot) {
                                $s = $record->currentEconomicSnapshot;
                                return "Modalidad: {$s->pricing_mode} · Base: {$s->base_amount} € · Estándar: {$s->standard_amount} € · Total: {$s->final_amount} €";
                            }
                            $service = $get('service_id') ? Service::find($get('service_id')) : null;
                            $source = $get('source_id') ? \App\Models\Source::find($get('source_id')) : null;
                            if (! $service || ! $source || ! $get('participants_count')) return 'Selecciona origen, servicio y participantes.';
                            try { $r = app(BookingPriceCalculator::class)->calculate($service, $source, (int) $get('participants_count')); $base=(float)$r['total_amount']; $custom=$get('economic_custom_enabled') ? (float)($get('economic_custom_amount') ?? $base) : $base; $discount=$get('economic_discount_enabled') ? (float)($get('economic_discount_value') ?? 0) : 0; $discountAmount=$get('economic_discount_type') === 'fixed' ? $discount : round($custom*$discount/100,2); $final=max(0,$custom-$discountAmount); $mode=['per_participant'=>'Por participante','fixed_booking'=>'Precio fijo por reserva','tiered'=>'Por tramos'][$r['mode']] ?? $r['mode']; return "Modalidad: {$mode} · Ordinario: {$r['total_amount']} € · Descuento: ".number_format($discountAmount,2,'.','')." € · Importe final: ".number_format($final,2,'.','')." €"; }
                            catch (\Throwable $e) { return 'La configuración económica no es válida.'; }
                        })->live()->columnSpanFull(),
                        Checkbox::make('economic_custom_enabled')->label('Establecer precio personalizado')->visible(fn (): bool => auth()->user()?->can('manageBookingEconomics') ?? false)->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))->dehydrated(false),
                        Checkbox::make('economic_changed')->label('Modificar condiciones económicas')->visible(fn (string $operation): bool => $operation === 'edit' && (auth()->user()?->can('manageBookingEconomics') ?? false))->live()->dehydrated(false),
                        Checkbox::make('economic_recalculate')->label('Recalcular con catálogo actual')->visible(fn (Get $get): bool => (bool) $get('economic_changed') && (auth()->user()?->can('manageBookingEconomics') ?? false))->live()->dehydrated(false),
                        TextInput::make('economic_custom_amount')->label('Precio personalizado')->numeric()->minValue(0)->prefix('€')->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))->visible(fn (Get $get): bool => (bool) $get('economic_custom_enabled'))->dehydrated(false),
                        Checkbox::make('economic_discount_enabled')->label('Aplicar descuento comercial')->visible(fn (): bool => auth()->user()?->can('manageBookingEconomics') ?? false)->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))->dehydrated(false),
                        Select::make('economic_discount_type')->label('Tipo de descuento')->options(['percentage'=>'Porcentual','fixed'=>'Importe fijo'])->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))->visible(fn (Get $get): bool => (bool) $get('economic_discount_enabled'))->dehydrated(false),
                        TextInput::make('economic_discount_value')->label('Valor del descuento')->numeric()->minValue(0)->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))->visible(fn (Get $get): bool => (bool) $get('economic_discount_enabled'))->dehydrated(false),
                        Textarea::make('economic_reason')->label('Motivo de modificación')->required(fn (Get $get): bool => (bool) $get('economic_custom_enabled') || (bool) $get('economic_discount_enabled'))->visible(fn (Get $get): bool => (bool) $get('economic_custom_enabled') || (bool) $get('economic_discount_enabled'))->dehydrated(false)->columnSpanFull(),
                    ])->columns(2),

                Section::make('Fecha y estado')
                    ->description('Las reservas pendientes no bloquean disponibilidad. Los plazos de antelación para reprogramar o cancelar afectan a reservas previamente confirmadas y se calculan respecto a su inicio original.')
                    ->schema([
                        DatePicker::make('booking_date')
                            ->live()
                            ->label('Fecha')
                            ->native(false)
                            ->minDate(fn ($record) => $record ? null : today())
                            ->afterStateHydrated(function ($component, $record) {
                                if ($record?->starts_at || $record?->requested_date) {
                                    $component->state(
                                        ($record->starts_at ?? $record->requested_date)->toDateString()
                                    );
                                }
                            }),

                        TimePicker::make('start_time')
                            ->live()
                            ->label('Hora inicio')
                            ->seconds(false)
                            ->afterStateHydrated(function ($component, $record) {
                                $component->state($record?->starts_at?->format('H:i'));
                            }),

                        TextInput::make('duration_minutes')
                            ->live(onBlur: true)
                            ->label('Duración en minutos')
                            ->numeric()->integer()->minValue(1)
                            ->default(60)
                            ->afterStateHydrated(function ($component, $record) {
                                if ($record?->starts_at && $record?->ends_at) {
                                    $component->state((int) $record->starts_at->diffInMinutes($record->ends_at));
                                }
                            }),

                        Select::make('status')
                            ->label('Estado')
                            ->options(function (?Booking $record, string $operation): array {
                                $options = $operation === 'create' || ! $record
                                    ? ['pendiente' => 'Pendiente']
                                    : [$record->status => ucfirst($record->status)];
                                if ((! $record || $record->status === 'pendiente') && Gate::allows('confirmBooking', $record ?? Booking::class)) {
                                    $options['confirmada'] = 'Confirmada';
                                }
                                if ($operation !== 'create' && $record && Gate::allows('cancelBooking', $record)) {
                                    $options['cancelada'] = 'Cancelada';
                                }

                                return $options;
                            })
                            ->default('pendiente')
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                BookingCalendarOverride::reset($set);
                                BookingNoticeOverride::reset($set);
                            })
                            ->required(),
                        ...BookingCalendarOverride::components(),
                        ...BookingNoticeOverride::components(),
                    ])
                    ->columns(3),

                Section::make('Notas')
                    ->schema([
                        Textarea::make('notes')
                            ->label('Notas internas')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
