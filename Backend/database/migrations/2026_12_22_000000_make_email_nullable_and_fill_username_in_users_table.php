<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Las cuentas se identifican por su nombre de usuario y el correo pasa a ser opcional.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        // Nombres que no se pueden asignar, como claves: los reservados y los que ya tiene alguien.
        $taken = array_fill_keys([
            ...config('kudos.profiles.reserved_usernames'),
            ...config('catalog.reserved_slugs'),
            ...DB::table('users')->whereNotNull('username')->pluck('username'),
        ], true);

        // Por antigüedad: si dos cuentas se llaman igual, la primera se queda el nombre sin número.
        $users = DB::table('users')->whereNull('username')->orderBy('created_at')->orderBy('id')->get(['id', 'name']);

        foreach ($users as $user) {
            $base = $this->usernameFrom($user->name);
            $username = $base;

            for ($number = 2; isset($taken[$username]); $number++) {
                $username = substr($base, 0, 30 - strlen((string) $number)).$number;
            }

            $taken[$username] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }
    }

    /**
     * Los nombres asignados se quedan: la versión anterior ya admite `username`.
     */
    public function down(): void
    {
        DB::table('users')->whereNull('email')->update(['email' => DB::raw("id || '@sin-correo.invalid'")]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }

    /**
     * Pasa un nombre al formato del nombre de usuario: de 3 a 30 caracteres [a-z0-9_].
     */
    private function usernameFrom(string $name): string
    {
        $username = trim(preg_replace('/[^a-z0-9_]+/', '_', Str::lower(Str::ascii($name))), '_');

        if (strlen($username) < 3) {
            $username = rtrim("usuario_{$username}", '_');
        }

        return substr($username, 0, 30);
    }
};
