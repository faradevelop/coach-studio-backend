<?php // database/factories/EquipmentFactory.php
namespace Database\Factories;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class EquipmentFactory extends Factory
{
    protected $model = Equipment::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word();

        return ['slug' => Str::slug($name), 'name' => $name, 'name_fa' => null];
    }
}
