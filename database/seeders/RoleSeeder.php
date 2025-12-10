<?php 
namespace Database\Seeders;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void{
        $roles = [
            'superadmin',
            'admin',
            'koordinator',
            'tehnicki',
            'izvrsni',
            'rukovodilac',
            'nabavka',
            'projektant',
            'saradnik',
            'investitor',
        ];
        
        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role]);
        }

        // $user = User::first();
        // if ($user) {
        //     $user->assignRole('superadmin');
        // }
    }
}