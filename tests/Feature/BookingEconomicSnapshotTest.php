<?php
namespace Tests\Feature;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Source;
use App\Services\BookingEconomicService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Database\Seeders\RolesSeeder;
use App\Models\User;

class BookingEconomicSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private function booking(): Booking
    {
        $service = Service::create(['name'=>'Servicio económico','price'=>'20.00','pricing_mode'=>'per_participant']);
        $source = Source::create(['name'=>'Origen económico','slug'=>'economic','api_token'=>'economic-token','is_active'=>true]);
        $service->sources()->attach($source, ['price'=>null,'pricing_mode'=>null,'is_active'=>true]);
        $customer = Customer::create(['first_name'=>'Cliente','last_name'=>'Prueba','email'=>'economic@example.test']);
        return Booking::create(['customer_id'=>$customer->id,'service_id'=>$service->id,'source_id'=>$source->id,'booking_mode'=>'date_only','status'=>'pendiente','participants_count'=>3]);
    }

    public function test_snapshot_is_created_once_and_remains_historical_after_catalog_change(): void
    {
        $booking=$this->booking(); $service=app(BookingEconomicService::class);
        $first=$service->snapshot($booking); $again=$service->snapshot($booking->fresh());
        $this->assertSame($first->id,$again->id); $this->assertSame(1,$booking->economicSnapshots()->count());
        $booking->service->update(['price'=>'99.00']);
        $this->assertSame('60.00',$booking->economicSnapshots()->first()->final_amount);
    }

    public function test_changed_participants_replace_current_and_keep_history(): void
    {
        $booking=$this->booking(); $service=app(BookingEconomicService::class);
        $service->snapshot($booking); $booking->update(['participants_count'=>4]); $current=$service->snapshot($booking->fresh());
        $this->assertSame(2,$booking->economicSnapshots()->count()); $this->assertTrue($current->is_current); $this->assertSame(1,$booking->economicSnapshots()->where('is_current',true)->count());
    }

    public function test_manual_price_and_discount_create_a_traceable_snapshot(): void
    {
        $this->seed(RolesSeeder::class);
        $actor = User::create(['name'=>'Gestor','email'=>'gestor-economic@test','password'=>'secret'])->assignRole('manager');
        $booking = $this->booking();
        app(BookingEconomicService::class)->snapshot($booking);
        $snapshot = app(BookingEconomicService::class)->modify($booking, $actor, '100.00', 'percentage', '10', 'Ajuste comercial');
        $this->assertSame('90.00', $snapshot->final_amount);
        $this->assertSame('Ajuste comercial', $snapshot->modification_reason);
        $this->assertSame(2, $booking->economicSnapshots()->count());
    }

    public function test_recalculation_does_not_create_intermediate_snapshot_and_is_idempotent(): void
    {
        $this->seed(RolesSeeder::class);
        $actor = User::create(['name'=>'Admin económico','email'=>'admin-economic@test','password'=>'secret'])->assignRole('admin');
        $booking = $this->booking();
        $service = app(BookingEconomicService::class);
        $service->snapshot($booking);
        $before = $booking->economicSnapshots()->count();
        $result = $service->modify($booking, $actor, null, null, null, 'Recálculo', true);
        $this->assertSame($before, $booking->economicSnapshots()->count());
        $this->assertTrue($result->is_current);
        $this->assertSame(1, $booking->economicSnapshots()->where('is_current', true)->count());
    }

    public function test_fixed_discount_and_zero_custom_price_are_preserved(): void
    {
        $this->seed(RolesSeeder::class);
        $actor = User::create(['name'=>'Gestor','email'=>'manager-economic@test','password'=>'secret'])->assignRole('manager');
        $booking = $this->booking();
        $service = app(BookingEconomicService::class);
        $service->snapshot($booking);
        $discounted = $service->modify($booking, $actor, null, 'fixed', '5.00', 'Descuento fijo');
        $this->assertSame('55.00', $discounted->final_amount);
        $free = $service->modify($booking, $actor, '0.00', null, null, 'Precio gratuito');
        $this->assertSame('0.00', $free->custom_amount);
        $this->assertSame('0.00', $free->final_amount);
        $this->assertSame(3, $booking->economicSnapshots()->count());
    }

    public function test_invalid_modification_requires_reason_and_rolls_back(): void
    {
        $this->seed(RolesSeeder::class);
        $actor = User::create(['name'=>'Gestor','email'=>'manager-invalid@test','password'=>'secret'])->assignRole('manager');
        $booking = $this->booking();
        $service = app(BookingEconomicService::class);
        $service->snapshot($booking);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $service->modify($booking, $actor, '99.00', 'fixed', '100.00', null);
        } finally {
            $this->assertSame(1, $booking->economicSnapshots()->count());
            $this->assertSame('60.00', $booking->economicSnapshots()->first()->final_amount);
        }
    }

    public function test_database_unique_key_allows_history_but_rejects_second_current_snapshot(): void
    {
        $booking = $this->booking();
        $snapshot = $booking->economicSnapshots()->create(['is_current'=>true,'current_booking_key'=>$booking->id,'currency'=>'EUR','participants_count'=>3,'final_amount'=>'60.00']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        $booking->economicSnapshots()->create(['is_current'=>true,'current_booking_key'=>$booking->id,'currency'=>'EUR','participants_count'=>3,'final_amount'=>'60.00']);
    }

    public function test_operator_cannot_modify_economic_snapshot(): void
    {
        $this->seed(RolesSeeder::class);
        $operator = User::create(['name'=>'Operador','email'=>'operator-economic@test','password'=>'secret'])->assignRole('operator');
        $booking = $this->booking();
        $service = app(BookingEconomicService::class);
        $service->snapshot($booking);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $service->modify($booking, $operator, '10.00', null, null, 'Intento no autorizado');
    }

    public function test_service_without_price_allows_booking_without_artificial_snapshot(): void
    {
        $booking = $this->booking();
        $booking->service->update(['price' => null]);
        $booking->service->sources()->updateExistingPivot($booking->source_id, ['price' => null]);
        $this->assertNull(app(BookingEconomicService::class)->snapshot($booking->fresh()));
        $this->assertDatabaseCount('booking_economic_snapshots', 0);
    }

    public function test_zero_catalog_price_creates_a_valid_snapshot(): void
    {
        $booking = $this->booking();
        $booking->service->update(['price' => '0.00']);
        $snapshot = app(BookingEconomicService::class)->snapshot($booking->fresh());
        $this->assertNotNull($snapshot);
        $this->assertSame('0.00', $snapshot->final_amount);
    }
}
