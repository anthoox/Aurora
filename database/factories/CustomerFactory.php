<?php
namespace Database\Factories;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
class CustomerFactory extends Factory { protected $model = Customer::class; public function definition(): array { return ['first_name'=>fake('es_ES')->firstName(),'last_name'=>fake('es_ES')->lastName(),'email'=>fake()->unique()->safeEmail(),'phone'=>fake('es_ES')->phoneNumber(),'metadata'=>null]; } }
