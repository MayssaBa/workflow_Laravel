<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;
use App\Models\Permission;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create permissions
        $permissions = [
            'project.create',
            'project.update',
            'project.delete',
            'task.assign',
            'task.update',
            'request.manage',
        ];

        foreach ($permissions as $name) {
            Permission::firstOrCreate([
                'name' => $name,
            ]);
        }

        // Create roles
        $admin = Role::firstOrCreate([
            'name' => 'admin',
        ]);

        $manager = Role::firstOrCreate([
            'name' => 'manager',
        ]);

        $employee = Role::firstOrCreate([
            'name' => 'employee',
        ]);

        // Give all permissions to admin
        $admin->permissions()->sync(
            Permission::pluck('id')->all()
        );

        // Give selected permissions to manager
        $manager->permissions()->sync(
            Permission::whereIn('name', [
                'project.create',
                'project.update',
                'task.assign',
            ])->pluck('id')->all()
        );

        // Give selected permissions to employee
        $employee->permissions()->sync(
            Permission::whereIn('name', [
                'task.update',
            ])->pluck('id')->all()
        );
    }
}
