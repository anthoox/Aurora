<?php

namespace App\Filament\Resources\Bookings\Schemas;

use App\Filament\Schemas\BookingCalendarOverride;
use App\Filament\Schemas\BookingNoticeOverride;
use App\Models\Booking;
use App\Models\Service;
use App\Models\Source;
use App\Services\CommercialRuleCalculator;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use App\Services\CommercialRuleEligibilityService;
use App\Models\CommercialRule;
use Filament\Forms\Components\Placeholder;
use App\Services\BookingPriceCalculator;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

class BookingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 5])->columnSpanFull()->schema([
                Group::make([self::mainDataSection(), self::schedulingSection(), self::commercialRulesSection(), self::manualEconomicsSection(), self::notesSection()])->columnSpan(['default' => 1, 'lg' => 3]),
                Group::make([self::economicSection()])->columnSpan(['default' => 1, 'lg' => 2]),
            ]),
        ]);
    }

    private static function mainDataSection(): Section
    {
        return Section::make('Datos principales')
            ->schema([
                Select::make('customer_id')
                    ->label('Cliente')
                    ->relationship('customer', 'email')
                    ->disabled(fn(string $operation): bool => $operation !== 'create')
                    ->dehydrated(fn(string $operation): bool => $operation === 'create')
                    ->searchable()
                    ->preload()
                    ->required(),

                Select::make('interaction_id')
                    ->label('Lead relacionado')
                    ->relationship('interaction', 'id')
                    ->searchable()
                    ->preload()
                    ->visible(fn($record) => filled($record?->interaction_id))
                    ->disabled(),

                Select::make('source_id')
                    ->label('Origen')
                    ->relationship('source', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn($set) => $set('service_id', null)),

                Select::make('service_id')
                    ->live()
                    ->label('Servicio')
                    ->options(function ($get) {
                        $sourceId = $get('source_id');

                        if (!$sourceId) {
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
                    ->required(fn($record) => !$record),
                TextInput::make('participants_count')
                    ->label('Participantes')
                    ->numeric()->integer()->minValue(1)
                    ->default(1)
                    ->live(onBlur: true)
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

            ->columns(2);
    }

    private static function economicSection(): Section
    {
        return Section::make('Información económica')
            ->schema([
                Placeholder::make('economic_summary')->label('Resumen económico')->content(fn(Get $get, ?Booking $record, string $operation) => self::economicSummary($get, $record, $operation))->live()->columnSpanFull(),
            ])->columns(2);
    }

    private static function manualEconomicsSection(): Section
    {
        return Section::make('Ajustes económicos manuales')
            ->visible(fn (): bool => auth()->user()?->can('manageBookingEconomics') ?? false)
            ->collapsible()
            ->collapsed()
            ->schema([
                Checkbox::make('economic_custom_enabled')
                    ->label('Establecer precio personalizado')
                    ->visible(fn (): bool => auth()->user()?->can('manageBookingEconomics') ?? false)
                    ->live()
                    ->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))
                    ->dehydrated(false),
                Checkbox::make('economic_changed')
                    ->label('Modificar condiciones económicas')
                    ->visible(fn (string $operation): bool => $operation === 'edit' && (auth()->user()?->can('manageBookingEconomics') ?? false))
                    ->live()->dehydrated(false),
                Checkbox::make('economic_recalculate')
                    ->label('Recalcular con catálogo actual')
                    ->visible(fn (Get $get): bool => (bool) $get('economic_changed') && (auth()->user()?->can('manageBookingEconomics') ?? false))
                    ->live()->dehydrated(false),
                TextInput::make('economic_custom_amount')
                    ->label('Precio personalizado')->numeric()->minValue(0)->prefix('€')
                    ->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))
                    ->visible(fn (Get $get): bool => (bool) $get('economic_custom_enabled'))
                    ->dehydrated(false),
                Checkbox::make('economic_discount_enabled')
                    ->label('Aplicar descuento manual')
                    ->visible(fn (): bool => auth()->user()?->can('manageBookingEconomics') ?? false)
                    ->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))
                    ->dehydrated(false),
                Select::make('economic_discount_type')
                    ->label('Tipo de descuento')->options(['percentage' => 'Porcentual', 'fixed' => 'Importe fijo'])
                    ->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))
                    ->visible(fn (Get $get): bool => (bool) $get('economic_discount_enabled'))
                    ->dehydrated(false),
                TextInput::make('economic_discount_value')
                    ->label('Valor del descuento')->numeric()->minValue(0)
                    ->live()->afterStateUpdated(fn (Set $set): mixed => $set('economic_changed', true))
                    ->visible(fn (Get $get): bool => (bool) $get('economic_discount_enabled'))
                    ->dehydrated(false),
                Textarea::make('economic_reason')
                    ->label('Motivo de modificación')
                    ->required(fn (Get $get): bool => (bool) $get('economic_custom_enabled') || (bool) $get('economic_discount_enabled'))
                    ->visible(fn (Get $get): bool => (bool) $get('economic_custom_enabled') || (bool) $get('economic_discount_enabled'))
                    ->dehydrated(false)->columnSpanFull(),
            ])->columns(2);
    }

    private static function economicSummary(Get $get, ?Booking $record, string $operation): HtmlString|string
    {
        $ordinary = $final = null;
        $applied = [];
        $warning = '';
        $participants = (int) $get('participants_count');
        if ($operation === 'edit' && $record?->currentEconomicSnapshot) {
            $snapshot = $record->currentEconomicSnapshot;
            $ordinary = $snapshot->standard_amount === null ? null : (float) $snapshot->standard_amount;
            $final = (float) $snapshot->final_amount;
            $participants = (int) $snapshot->participants_count;
            $warning = 'Importe histórico guardado. No representa una nueva valoración.';
            if ($ordinary !== null) {
                $applied[] = ['label' => 'Ajustes históricos', 'amount' => $ordinary - $final];
            }
        } else {
            $service = Service::find($get('service_id'));
            $source = Source::find($get('source_id'));
            if (! $service || ! $source || $participants < 1) {
                return 'Selecciona origen, servicio y participantes.';
            }
            try {
                if (! $source->services()->whereKey($service)->wherePivot('is_active', true)->exists()) {
                    throw new InvalidArgumentException('El servicio no está disponible en este origen.');
                }
                $ids = self::selectedIds($get);
                $authorized = auth()->user()?->can('manageBookingEconomics') ?? false;
                $custom = (bool) $get('economic_custom_enabled');
                $discount = (bool) $get('economic_discount_enabled');
                if (($custom || $discount) && ! $authorized) {
                    throw new InvalidArgumentException('Ajustes manuales no autorizados.');
                }
                if ($ids !== []) {
                    if ($operation !== 'create' || ! auth()->user()?->can('bookings.apply-commercial-rules')) {
                        throw new InvalidArgumentException('Selección comercial no autorizada.');
                    }
                    if ($custom || $discount) {
                        throw new InvalidArgumentException('Retira los ajustes manuales para simular condiciones comerciales.');
                    }
                    $rules = CommercialRule::query()->whereIn('id', $ids)->get();
                    if ($rules->count() !== count($ids)) {
                        throw new InvalidArgumentException('Alguna condición seleccionada ya no está disponible.');
                    }
                    $result = app(CommercialRuleCalculator::class)->calculate($service, $source, $participants, $rules->all(), null, self::commercialContext($get, $service, $source));
                    $ordinary = $result['ordinary'] === null ? null : (float) $result['ordinary'];
                    $final = (float) $result['final'];
                    foreach ($result['applied'] as $item) {
                        $applied[] = ['label' => $item['rule']->name, 'amount' => ($item['before'] - $item['after']) / 100];
                    }
                    $warning = implode(' ', $result['warnings']);
                } else {
                    $result = app(BookingPriceCalculator::class)->calculate($service, $source, $participants);
                    $ordinary = (float) $result['total_amount'];
                    $current = $ordinary;
                    if ($custom) {
                        $value = $get('economic_custom_amount');
                        if (! is_numeric($value) || (float) $value < 0) {
                            throw new InvalidArgumentException('Introduce un precio personalizado válido.');
                        }
                        $current = (float) $value;
                        $applied[] = ['label' => 'Precio personalizado', 'amount' => $ordinary - $current];
                    }
                    if ($discount) {
                        $value = $get('economic_discount_value');
                        $type = $get('economic_discount_type');
                        if (! is_numeric($value) || (float) $value < 0 || ! in_array($type, ['fixed', 'percentage'], true) || ($type === 'percentage' && (float) $value > 100)) {
                            throw new InvalidArgumentException('Introduce un descuento válido.');
                        }
                        $amount = min($current, $type === 'fixed' ? (float) $value : round($current * (float) $value / 100, 2));
                        $current -= $amount;
                        $applied[] = ['label' => 'Descuento manual', 'amount' => $amount];
                    }
                    $final = max(0, $current);
                }
            } catch (InvalidArgumentException $e) {
                $warning = $e->getMessage();
                $final = null;
                $applied = [];
            }
        }
        $saving = $ordinary !== null && $final !== null ? $ordinary - $final : null;
        $savingPercent = $saving !== null && $ordinary > 0 ? $saving / $ordinary * 100 : 0;
        return new HtmlString(view('filament.components.economic-summary', compact('ordinary', 'final', 'participants', 'applied', 'warning', 'saving', 'savingPercent'))->render());
    }

    private static function selectedIds(Get $get): array
    {
        $ids = (array) ($get('commercial_rule_ids') ?? []);
        foreach ($ids as $id) {
            if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id) || (int) $id < 1) {
                throw new InvalidArgumentException('Identificador comercial inválido.');
            }
        }
        $ids = array_map('intval', $ids);
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Condiciones comerciales duplicadas.');
        }
        return $ids;
    }

    private static function commercialContext(Get $get, Service $service, Source $source): array
    {
        return ['service' => $service, 'source' => $source, 'participants' => (int) $get('participants_count'), 'contract_date' => now(), 'booking_date' => $get('booking_date')];
    }

    private static function compatibleRules(Get $get): \Illuminate\Support\Collection
    {
        if (! auth()->user()?->can('bookings.apply-commercial-rules')) return collect();
        $service = Service::find($get('service_id'));
        $source = Source::find($get('source_id'));
        if (! $service || ! $source || (int) $get('participants_count') < 1 || ! $get('booking_date')) return collect();
        if (! $source->services()->whereKey($service)->wherePivot('is_active', true)->exists()) return collect();
        return collect(app(CommercialRuleEligibilityService::class)->compatible(self::commercialContext($get, $service, $source)))->keyBy('id');
    }

    private static function commercialRulesSection(): Section
    {
        return Section::make('Tarifas y promociones')
            ->description('Selección provisional. Todavía no se pueden guardar reservas con estas condiciones.')
            ->visible(fn (string $operation): bool => $operation === 'create' && (auth()->user()?->can('bookings.apply-commercial-rules') ?? false))
            ->schema([
                CheckboxList::make('commercial_rule_ids')
                    ->label('Condiciones comerciales')
                    ->options(function (Get $get): array {
                        $options = self::compatibleRules($get)->map(fn (CommercialRule $rule) => $rule->name . ' · ' . self::commercialRuleLabel($rule))->all();
                        foreach ((array) ($get('commercial_rule_ids') ?? []) as $id) {
                            if (! is_scalar($id) || ! ctype_digit((string) $id)) continue;
                            $options[$id] ??= 'Condición no compatible #' . $id . ' (retirar)';
                        }
                        return $options;
                    })
                    ->descriptions(fn (Get $get): array => self::compatibleRules($get)->map(fn (CommercialRule $rule) => self::commercialRuleDescription($rule))->all())
                    ->live()->dehydrated(false)->columnSpanFull(),
                Placeholder::make('commercial_rule_warning')->hiddenLabel()->content(function (Get $get): string {
                    $compatible = self::compatibleRules($get);
                    try { $selected = self::selectedIds($get); } catch (InvalidArgumentException $e) { return $e->getMessage(); }
                    if (array_diff($selected, $compatible->keys()->all())) return 'Retira las condiciones que ya no son compatibles.';
                    if (! $get('service_id') || ! $get('source_id') || ! $get('booking_date') || (int) $get('participants_count') < 1) return 'Completa origen, servicio, fecha y participantes.';
                    if ($compatible->isEmpty()) return 'No existen ofertas compatibles.';
                    $rules = $compatible->only($selected);
                    if ($rules->count() > 1 && $rules->contains(fn ($rule) => ! $rule->stackable)) return 'Todas las condiciones combinadas deben ser acumulables.';
                    if ($rules->filter(fn ($rule) => $rule->type->value === 'tarifa')->count() > 1) return 'Solo puede seleccionarse una tarifa especial.';
                    return '';
                })->columnSpanFull(),
            ])->collapsible();
    }

    private static function commercialRuleLabel(CommercialRule $rule): string
    {
        $value = number_format((float) $rule->value, 2, ',', '.');
        return match ($rule->mode->value) {
            'percentage_discount' => '−' . $value . ' %',
            'fixed_discount_booking' => '−' . $value . ' € por reserva',
            'fixed_discount_participant' => '−' . $value . ' € por persona',
            'per_participant' => $value . ' € por persona',
            default => $value . ' € por reserva',
        };
    }

    private static function commercialRuleDescription(CommercialRule $rule): string
    {
        $limits = ($rule->min_participants === null ? 'Sin mínimo' : 'Mín. ' . $rule->min_participants) . ' / ' . ($rule->max_participants === null ? 'Sin máximo' : 'Máx. ' . $rule->max_participants);
        return self::commercialRuleModeLabel($rule->mode) . ' · ' . ($rule->is_group ? 'Oferta para grupos' : 'Oferta general') . ' · ' . $limits . ' · ' . ($rule->stackable ? 'Acumulable' : 'No acumulable');
    }

    private static function commercialRuleModeLabel(\App\Enums\CommercialRuleMode $mode): string { return match ($mode->value) { 'fixed_booking' => 'Precio fijo por reserva', 'per_participant' => 'Precio por participante', 'percentage_discount' => 'Descuento porcentual', 'fixed_discount_booking' => 'Descuento fijo por reserva', 'fixed_discount_participant' => 'Descuento fijo por participante', default => $mode->value, }; }


    private static function schedulingSection(): Section
    {
        return Section::make('Fecha y estado')
            ->description('Las reservas pendientes no bloquean disponibilidad. Los plazos de antelación para reprogramar o cancelar afectan a reservas previamente confirmadas y se calculan respecto a su inicio original.')
            ->schema([
                DatePicker::make('booking_date')
                    ->live()
                    ->label('Fecha')
                    ->native(false)
                    ->minDate(fn($record) => $record ? null : today())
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
                        $options = $operation === 'create' || !$record
                            ? ['pendiente' => 'Pendiente']
                            : [$record->status => ucfirst($record->status)];
                        if ((!$record || $record->status === 'pendiente') && Gate::allows('confirmBooking', $record ?? Booking::class)) {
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
            ->columns(3);
    }

    private static function notesSection(): Section
    {
        return Section::make('Notas')
            ->schema([
                Textarea::make('notes')
                    ->label('Notas internas')
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }
}
