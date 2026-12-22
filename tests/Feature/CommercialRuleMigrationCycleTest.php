<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
class CommercialRuleMigrationCycleTest extends TestCase {
 use RefreshDatabase;
 private string $path='database/migrations/2026_12_22_000000_add_is_group_to_commercial_rules.php';
 public function test_up_down_up_preserves_previous_tables(): void {
  $this->assertTrue(Schema::hasColumn('commercial_rules','is_group'));
  $this->assertTrue(Schema::hasTable('booking_economic_snapshots'));
  Artisan::call('migrate:rollback',['--path'=>$this->path,'--force'=>true]);
  $this->assertFalse(Schema::hasColumn('commercial_rules','is_group'));
  $this->assertTrue(Schema::hasTable('commercial_rules'));
  $this->assertTrue(Schema::hasTable('booking_economic_snapshots'));
  Artisan::call('migrate',['--path'=>$this->path,'--force'=>true]);
  $this->assertTrue(Schema::hasColumn('commercial_rules','is_group'));
 }
}
