<?php
namespace Database\Factories;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
class SourceFactory extends Factory { protected $model = Source::class; public function definition(): array { $name=fake('es_ES')->unique()->company(); return ['name'=>$name,'slug'=>Str::slug($name).'-'.fake()->unique()->numberBetween(1,9999),'api_token'=>Str::random(40),'is_active'=>true,'slot_interval_minutes'=>30]; } }
