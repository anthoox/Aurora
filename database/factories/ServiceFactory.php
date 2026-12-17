<?php
namespace Database\Factories;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
class ServiceFactory extends Factory { protected $model = Service::class; public function definition(): array { return ['name'=>fake('es_ES')->unique()->words(3,true),'description'=>fake('es_ES')->sentence(),'price'=>fake()->randomFloat(2,15,90),'pricing_mode'=>'per_participant']; } }
