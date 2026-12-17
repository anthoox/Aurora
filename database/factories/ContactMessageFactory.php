<?php
namespace Database\Factories;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;
class ContactMessageFactory extends Factory { protected $model = ContactMessage::class; public function definition(): array { return ['customer_id'=>null,'interaction_id'=>null,'source_id'=>null,'first_name'=>fake('es_ES')->firstName(),'last_name'=>fake('es_ES')->lastName(),'email'=>fake()->safeEmail(),'phone'=>fake('es_ES')->phoneNumber(),'message'=>fake('es_ES')->paragraph(),'custom_fields'=>null,'status'=>'nuevo']; } }
