<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Social\ConnectionService;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

trait CreatesConversations
{
    protected function person(string $username): User
    {
        return User::factory()
            ->publicProfile(['birthdate' => '1990-05-10', 'soulmates_enabled' => true])
            ->create(['username' => $username]);
    }

    protected function connected(User $user, User $other): void
    {
        app(ConnectionService::class)->connect($user, $other);
        $this->assertSame('connected', app(ConnectionService::class)->connect($other, $user));
    }

    protected function as(User $user): static
    {
        Sanctum::actingAs($user->fresh());

        return $this;
    }

    protected function messagesUrl(User $partner): string
    {
        return "/api/conversations/{$partner->id}/messages";
    }

    protected function send(User $user, User $partner, string $body, int $status = 201, ?string $clientId = null): TestResponse
    {
        return $this->as($user)->postJson($this->messagesUrl($partner), [
            'client_id' => $clientId ?? (string) Str::uuid(),
            'body' => $body,
        ])->assertStatus($status);
    }
}
