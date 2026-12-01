<?php

namespace Database\Seeders;

use App\Models\Rol;
use Illuminate\Database\Seeder;

class RolSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'administrador' => 'Administrador',
            'rector' => 'Rector',
            'docente' => 'Docente',
            'estudiante' => 'Estudiante',
        ] as $slug => $name) {
            Rol::firstOrCreate(
                ['slug' => $slug],
                [
                    'name_role' => $name,
                    'description' => "Rol {$name} de EASYmatric",
                ]
            );
        }
    }
}
