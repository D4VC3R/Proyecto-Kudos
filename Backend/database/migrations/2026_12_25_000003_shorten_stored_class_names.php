<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cambia las clases de PHP guardadas en las columnas polimórficas y en el tipo de los avisos por nombres cortos.
 */
return new class extends Migration
{
    private const MODELS = [
        'App\Models\Category' => 'category',
        'App\Models\Item' => 'item',
        'App\Models\ItemComment' => 'comment',
        'App\Models\Message' => 'message',
        'App\Models\Proposal' => 'proposal',
        'App\Models\User' => 'user',
        'App\Models\UserList' => 'list',
    ];

    private const NOTIFICATIONS = [
        'App\Notifications\BadgeEarnedNotification' => 'badge_earned',
        'App\Notifications\CommentRepliedNotification' => 'comment_replied',
        'App\Notifications\ConnectedNotification' => 'connected',
        'App\Notifications\ContentRemovedNotification' => 'content_removed',
        'App\Notifications\LevelReachedNotification' => 'level_reached',
        'App\Notifications\ListLikedNotification' => 'list_liked',
        'App\Notifications\NewFollowerNotification' => 'new_follower',
        'App\Notifications\UsernameAssignedNotification' => 'username_assigned',
        'App\Notifications\WishlistReleasedNotification' => 'wishlist_released',
    ];

    private const COLUMNS = [
        ['kudos_transactions', 'reference_type', self::MODELS],
        ['reports', 'reportable_type', self::MODELS],
        ['notifications', 'notifiable_type', self::MODELS],
        ['notifications', 'type', self::NOTIFICATIONS],
        ['model_has_roles', 'model_type', self::MODELS],
        ['model_has_permissions', 'model_type', self::MODELS],
    ];

    /**
     * Se detiene si encuentra un valor desconocido. Los nombres cortos valen: una migración anterior que envíe avisos
     * con el código actual ya los guarda así.
     */
    public function up(): void
    {
        foreach (self::COLUMNS as [$table, $column, $names]) {
            $unknown = DB::table($table)->whereNotIn($column, [...array_keys($names), ...$names])->distinct()->pluck($column);

            if ($unknown->isNotEmpty()) {
                throw new RuntimeException("{$table}.{$column} guarda clases desconocidas: {$unknown->implode(', ')}.");
            }

            $this->replace($table, $column, $names);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::COLUMNS as [$table, $column, $names]) {
            $this->replace($table, $column, array_flip($names));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param  array<string, string>  $names */
    private function replace(string $table, string $column, array $names): void
    {
        foreach ($names as $from => $to) {
            DB::table($table)->where($column, $from)->update([$column => $to]);
        }
    }
};
