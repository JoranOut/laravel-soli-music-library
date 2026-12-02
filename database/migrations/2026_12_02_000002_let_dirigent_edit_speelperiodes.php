<?php

use App\Support\PermissionMatrix;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        PermissionMatrix::sync();

        Role::findByName('dirigent')->givePermissionTo('edit speelperiode');
    }

    public function down(): void
    {
        Role::findByName('dirigent')->revokePermissionTo('edit speelperiode');
    }
};
