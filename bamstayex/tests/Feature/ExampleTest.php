<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_homepage_shows_active_tenant_bedspaces_as_occupied(): void
    {
        Schema::create('property_rooms', function (Blueprint $table): void {
            $table->string('id', 20)->primary();
            $table->string('room_number', 60);
            $table->string('name', 100);
            $table->text('description');
            $table->json('features');
            $table->decimal('monthly_rate', 10, 2);
            $table->string('status', 20);
        });
        Schema::create('property_bedspaces', function (Blueprint $table): void {
            $table->string('id', 30)->primary();
            $table->string('room_id', 20);
            $table->string('label', 60);
            $table->string('status', 20);
        });
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('room_id', 20);
            $table->string('bedspace_id', 30);
            $table->string('status', 20);
        });

        DB::table('property_rooms')->insert([
            'id' => 'room-1',
            'room_number' => 'Room 1',
            'name' => 'Room 1',
            'description' => 'Test room',
            'features' => '[]',
            'monthly_rate' => 1800,
            'status' => 'active',
        ]);
        DB::table('property_bedspaces')->insert([
            ['id' => 'room-1-b1', 'room_id' => 'room-1', 'label' => 'Bed A', 'status' => 'available'],
            ['id' => 'room-1-b2', 'room_id' => 'room-1', 'label' => 'Bed B', 'status' => 'available'],
        ]);
        DB::table('tenants')->insert([
            'room_id' => 'room-1',
            'bedspace_id' => 'room-1-b1',
            'status' => 'active',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('1 of 2 bedspaces available')
            ->assertSee('"status":"occupied"', false);
    }
}
