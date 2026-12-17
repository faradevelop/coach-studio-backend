<?php

namespace Tests\Feature;

use App\Enums\BodyPart;
use App\Models\Equipment;
use App\Models\Muscle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private function muscle(string $slug, string $name, string $region): Muscle
    {
        return Muscle::create(['slug' => $slug, 'name' => $name, 'name_fa' => null, 'region' => $region]);
    }

    public function test_body_parts_list_every_part_in_order_with_their_muscles(): void
    {
        $this->muscle('triceps_brachii', 'Triceps Brachii', 'upper_arms');
        $this->muscle('biceps_brachii', 'Biceps Brachii', 'upper_arms');
        $this->muscle('pectoralis_major', 'Pectoralis Major', 'chest');
        Sanctum::actingAs(User::factory()->create());

        $data = $this->getJson('/api/v1/body-parts')->assertOk()->json('data');

        $this->assertSame(array_map(fn ($p) => $p->value, BodyPart::cases()), array_column($data, 'slug'));
        $this->assertSame(range(1, 9), array_column($data, 'sortOrder'));

        $byslug = array_column($data, null, 'slug');
        $this->assertSame('Chest', $byslug['chest']['name']);
        $this->assertSame('سینه', $byslug['chest']['nameFa']);
        $this->assertSame(['pectoralis_major'], array_column($byslug['chest']['muscles'], 'slug'));
        $this->assertSame(['biceps_brachii', 'triceps_brachii'], array_column($byslug['upper_arms']['muscles'], 'slug'));
        $this->assertSame([], $byslug['full_body']['muscles']);
        $this->assertSame('upper_arms', $byslug['upper_arms']['muscles'][0]['region']);
    }

    public function test_muscles_are_a_flat_list_ordered_by_body_part_then_name(): void
    {
        $this->muscle('soleus', 'Soleus', 'lower_legs');
        $this->muscle('trapezius', 'Trapezius', 'back');
        $this->muscle('pectoralis_major', 'Pectoralis Major', 'chest');
        $this->muscle('latissimus_dorsi', 'Latissimus Dorsi', 'back');
        Sanctum::actingAs(User::factory()->admin()->create());

        $data = $this->getJson('/api/v1/muscles')->assertOk()->json('data');

        $this->assertSame(['pectoralis_major', 'latissimus_dorsi', 'trapezius', 'soleus'], array_column($data, 'slug'));
        $this->assertArrayHasKey('nameFa', $data[0]);
        $this->assertArrayNotHasKey('group', $data[0]);
    }

    public function test_equipment_is_listed_by_name(): void
    {
        Equipment::create(['slug' => 'rower', 'name' => 'Rower', 'name_fa' => 'روئینگ']);
        Equipment::create(['slug' => 'ab_wheel', 'name' => 'Ab Wheel']);
        Sanctum::actingAs(User::factory()->create());

        $data = $this->getJson('/api/v1/equipment')->assertOk()->json('data');

        $this->assertSame(['ab_wheel', 'rower'], array_column($data, 'slug'));
        $this->assertSame('روئینگ', $data[1]['nameFa']);
    }

    public function test_catalog_endpoints_require_authentication_and_are_read_only(): void
    {
        foreach (['muscles', 'equipment', 'body-parts'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertStatus(401);
        }

        Sanctum::actingAs(User::factory()->admin()->create());

        foreach (['muscles', 'equipment', 'body-parts'] as $path) {
            $this->postJson("/api/v1/{$path}", [])->assertStatus(405);
        }
    }

    public function test_muscle_groups_endpoint_no_longer_exists(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/muscle-groups')->assertStatus(404);
    }
}
