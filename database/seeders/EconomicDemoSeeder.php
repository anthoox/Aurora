<?php
namespace Database\Seeders;
use App\Models\Service;
use App\Models\ServicePricingTier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
class EconomicDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) throw new \RuntimeException('EconomicDemoSeeder está desactivado en producción.');
        if (! Schema::hasTable('booking_economic_snapshots')) throw new \RuntimeException('Aplica primero la migración económica en el entorno de pruebas.');
        $demoNames = ['Experiencia de baile flamenco','Clase de guitarra flamenca','Taller de cajon'];
        $services = Service::query()->whereIn('name', $demoNames)->orderByRaw('FIELD(name, ?, ?, ?)', $demoNames)->get();
        DB::transaction(function () use ($services): void {
        foreach ($services as $index => $service) {
            $service->update(['pricing_mode'=>$index === 0 ? 'per_participant' : ($index === 1 ? 'fixed_booking' : 'tiered')]);
            if ($index === 2) ServicePricingTier::firstOrCreate(['service_id'=>$service->id,'source_id'=>null,'min_participants'=>10], ['max_participants'=>null,'type'=>'percentage_discount','amount'=>'20.00']);
        }
        });
    }
}
