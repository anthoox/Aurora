<?php
namespace Database\Factories;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Factories\Factory;
class BookingFactory extends Factory { protected $model = Booking::class; public function definition(): array { $start=fake()->dateTimeBetween('-30 days','+60 days'); return ['customer_id'=>null,'interaction_id'=>null,'service_id'=>null,'source_id'=>null,'booking_mode'=>'date_only','availability_policy'=>'blocking','requested_date'=>$start->format('Y-m-d'),'starts_at'=>$start,'ends_at'=>(clone $start)->modify('+60 minutes'),'status'=>fake()->randomElement(['pendiente','confirmada','cancelada','realizada']),'confirmation_cycle'=>0,'notes'=>null,'customer_message'=>null,'custom_fields'=>null,'participants_count'=>fake()->numberBetween(1,8),'language'=>'es','level'=>null]; } }
