<?php

use App\Models\User;
use App\Notifications\UsernameAssignedNotification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Avisa de su nombre de usuario a las cuentas anteriores, que son las que tienen correo. No queda constancia de
     * a cuáles se les asignó y cuáles lo habían elegido, y a todas les cambia la forma de entrar.
     */
    public function up(): void
    {
        User::query()->whereNotNull('email')->eachById(
            fn (User $user) => $user->notify(new UsernameAssignedNotification)
        );
    }

    public function down(): void
    {
        DB::table('notifications')->where('type', UsernameAssignedNotification::class)->delete();
    }
};
