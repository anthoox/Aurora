<?php
namespace Database\Factories;
use App\Models\Interaction;
use Illuminate\Database\Eloquent\Factories\Factory;
class InteractionFactory extends Factory { protected $model = Interaction::class; public function definition(): array { return ['customer_id'=>null,'source_id'=>null,'service_id'=>null,'status'=>fake()->randomElement(['nuevo','contactado','vendido','descartado']),'origin_type'=>'web','message'=>fake('es_ES')->paragraph(),'notes'=>null,'booking_mode'=>'request_only','requested_date'=>fake()->dateTimeBetween('-30 days','+60 days')->format('Y-m-d'),'requested_time'=>null,'submitted_first_name'=>fake('es_ES')->firstName(),'submitted_last_name'=>fake('es_ES')->lastName(),'submitted_email'=>fake()->safeEmail(),'submitted_phone'=>fake('es_ES')->phoneNumber(),'custom_fields'=>null]; } }
