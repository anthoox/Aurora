<?php
namespace Database\Seeders;

use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Customer;
use App\Models\Interaction;
use App\Models\Service;
use App\Models\Source;
use App\Models\User;
use Database\Factories\BookingFactory;
use Database\Factories\ContactMessageFactory;
use Database\Factories\CustomerFactory;
use Database\Factories\InteractionFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) throw new \RuntimeException('DemoSeeder desactivado en produccion.');
        DB::transaction(function (): void {
            $this->call(RolesSeeder::class);
            foreach ([['admin-demo@aurora.test','Administrador Demo','admin'],['gestor-demo@aurora.test','Gestor Demo','manager'],['operador-demo@aurora.test','Operador Demo','operator']] as [$email,$name,$role]) {
                $user=User::firstOrCreate(['email'=>$email],['name'=>$name,'password'=>Hash::make('aurora-demo')]); $user->syncRoles([$role]);
            }
            $names=['Experiencia de baile flamenco','Clase de guitarra flamenca','Taller de cajon','Cata de palos flamencos','Espectaculo flamenco intimo','Ruta historica del flamenco'];
            $services=collect($names)->map(function($name){$v=['description'=>'Actividad ficticia de demostracion','price'=>fake()->randomFloat(2,20,80)]; if(Schema::hasColumn('services','pricing_mode'))$v['pricing_mode']='per_participant'; return Service::firstOrCreate(['name'=>$name],$v);});
            $sources=collect(['Web Aurora','Agencia cultural','Reserva colaboradora'])->map(fn($name)=>Source::firstOrCreate(['name'=>$name],['slug'=>str()->slug($name),'api_token'=>str()->random(40),'is_active'=>true,'slot_interval_minutes'=>30]));
            foreach($sources as $source)foreach($services as $service){$pivot=['price'=>$service->price,'duration_minutes'=>60,'is_active'=>true];if(Schema::hasColumn('service_source','pricing_mode'))$pivot['pricing_mode']=Schema::hasColumn('services','pricing_mode')?$service->pricing_mode:null;$service->sources()->syncWithoutDetaching([$source->id=>$pivot]);}
            $customers=Customer::query()->get(); if($customers->count()<30)$customers=CustomerFactory::new()->count(30-$customers->count())->create()->merge(Customer::query()->get());
            for($i=Interaction::count();$i<50;$i++)InteractionFactory::new()->create(['customer_id'=>$customers->random()->id,'source_id'=>$sources->random()->id,'service_id'=>$services->random()->id]);
            for($i=ContactMessage::count();$i<20;$i++)ContactMessageFactory::new()->create(['customer_id'=>$customers->random()->id,'source_id'=>$sources->random()->id]);
            for($i=Booking::count();$i<60;$i++){ $start=now()->startOfDay()->addDays($i-30)->addHours(10+($i%8)); BookingFactory::new()->create(['customer_id'=>$customers->random()->id,'service_id'=>$services->random()->id,'source_id'=>$sources->random()->id,'requested_date'=>$start->toDateString(),'starts_at'=>$start,'ends_at'=>$start->copy()->addHour(),'status'=>$i<10?'realizada':($i<20?'cancelada':($i%3===0?'confirmada':'pendiente'))]); }
        });
    }
}
