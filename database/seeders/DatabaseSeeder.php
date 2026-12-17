<?php // database/seeders/DatabaseSeeder.php (جایگزین کامل)
namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AdminUserSeeder::class);
        // Muscles, equipment and exercises come from `php artisan exercises:import`.
    }
}
