<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Source;
use App\Services\BookingScheduler;
use Database\Seeders\RolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Filament\Resources\Bookings\Pages\EditBooking;
use Filament\Facades\Filament;
use Livewire\Livewire;

class BookingEconomicCreationTest extends TestCase
{
    use RefreshDatabase;

    private function context(): array
    {
        $this->seed(RolesSeeder::class);
        $actor = \App\Models\User::factory()->create()->assignRole('manager');
        $service = Service::create(['name' => 'Percusión demo', 'price' => '10.00', 'pricing_mode' => 'per_participant']);
        $source = Source::create(['name' => 'Agencia cultural', 'slug' => 'agencia-cultural', 'api_token' => 'economic-create', 'is_active' => true]);
        $service->sources()->attach($source, ['price' => null, 'pricing_mode' => null, 'is_active' => true, 'duration_minutes' => 60]);
        $customer = Customer::create(['first_name' => 'Cliente', 'email' => uniqid().'@example.test']);
        return [$actor, $service, $source, $customer];
    }

    private function data(Service $service, Source $source, Customer $customer, int $participants = 15): array
    {
        return ['customer_id'=>$customer->id,'source_id'=>$source->id,'service_id'=>$service->id,'booking_mode'=>'date_only','requested_date'=>now()->addDays(5)->toDateString(),'status'=>'pendiente','participants_count'=>$participants];
    }

    public function test_manual_creation_with_percentage_discount_persists_one_snapshot(): void
    {
        [$actor,$service,$source,$customer]=$this->context();
        $booking=app(BookingScheduler::class)->createManual($this->data($service,$source,$customer),$actor,economic:['discount_enabled'=>true,'discount_type'=>'percentage','discount_value'=>'50','reason'=>'Descuento grupo']);
        $snapshot=$booking->currentEconomicSnapshot;
        $this->assertSame('75.00',$snapshot->final_amount);
        $this->assertSame(1,$booking->economicSnapshots()->count());
    }

    public function test_manual_creation_with_fixed_discount_and_custom_price(): void
    {
        [$actor,$service,$source,$customer]=$this->context();
        $booking=app(BookingScheduler::class)->createManual($this->data($service,$source,$customer),$actor,economic:['discount_enabled'=>true,'discount_type'=>'fixed','discount_value'=>'25','reason'=>'Grupo']);
        $this->assertSame('125.00',$booking->currentEconomicSnapshot->final_amount);
        $customer2=Customer::create(['first_name'=>'Cliente 2','email'=>uniqid().'@example.test']);
        $booking2=app(BookingScheduler::class)->createManual($this->data($service,$source,$customer2),$actor,economic:['custom_enabled'=>true,'custom_amount'=>'80','reason'=>'Precio acordado']);
        $this->assertSame('80.00',$booking2->currentEconomicSnapshot->final_amount);
    }

    public function test_operator_cannot_submit_economic_adjustments(): void
    {
        $this->seed(RolesSeeder::class); $operator=\App\Models\User::factory()->create()->assignRole('operator');
        [$unused,$service,$source,$customer]=$this->context();
        $this->expectException(AuthorizationException::class);
        app(BookingScheduler::class)->createManual($this->data($service,$source,$customer),$operator,economic:['custom_enabled'=>true,'custom_amount'=>'1','reason'=>'No']);
    }

    public function test_economic_preview_page_renders_for_authorized_user(): void
    {
        [$actor,$service,$source,$customer]=$this->context(); $this->actingAs($actor);
        $this->get('/admin/bookings/create')->assertOk();
        $this->assertTrue(Booking::query()->doesntExist());
    }

    public function test_filament_edit_replaces_percentage_discount_and_keeps_history(): void
    {
        [$actor,$service,$source,$customer]=$this->context();
        $booking=app(BookingScheduler::class)->createManual($this->data($service,$source,$customer),$actor,economic:['discount_enabled'=>true,'discount_type'=>'percentage','discount_value'=>'50','reason'=>'Grupo']);
        Filament::setCurrentPanel(Filament::getPanel('admin')); $this->actingAs($actor);
        Livewire::test(EditBooking::class,['record'=>$booking->id])
            ->fillForm(['economic_changed'=>true,'economic_discount_enabled'=>true,'economic_discount_type'=>'percentage','economic_discount_value'=>'10','economic_reason'=>'Ajuste'])
            ->call('save');
        $booking->refresh();
        $this->assertSame('135.00',$booking->currentEconomicSnapshot->final_amount);
        $this->assertSame('10.0000',$booking->currentEconomicSnapshot->discount_value);
        $this->assertSame(2,$booking->economicSnapshots()->count());
        $this->assertSame('75.00',$booking->economicSnapshots()->where('is_current',false)->first()->final_amount);
    }
}
