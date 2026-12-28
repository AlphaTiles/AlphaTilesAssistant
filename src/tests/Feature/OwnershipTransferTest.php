<?php

namespace Tests\Feature;

use App\Models\Collaborator;
use App\Models\LanguagePack;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OwnershipTransferTest extends TestCase
{
    use DatabaseTransactions;

    /** @test */
    public function an_admin_can_transfer_ownership_to_a_collaborator(): void
    {
        $pack = LanguagePack::factory()->create();
        $oldOwner = $pack->owner;
        $newOwner = User::factory()->create();
        $admin = User::factory()->create();
        Collaborator::create(['languagepack_id' => $pack->id, 'user_id' => $newOwner->id]);
        $previousAdminEmail = $_ENV['ADMIN_EMAIL'] ?? null;
        $_ENV['ADMIN_EMAIL'] = $admin->email;

        try {
            $this->actingAs($admin)->from("/languagepack/users/{$pack->id}")
                ->post("/admin/languagepacks/{$pack->id}/owner/{$newOwner->id}")
                ->assertRedirect("/languagepack/users/{$pack->id}");
            $this->assertEquals($newOwner->id, $pack->fresh()->user_id);
            $this->assertDatabaseHas('collaborators', ['languagepack_id' => $pack->id, 'user_id' => $oldOwner->id]);
            $this->assertDatabaseMissing('collaborators', ['languagepack_id' => $pack->id, 'user_id' => $newOwner->id]);
        } finally {
            if ($previousAdminEmail === null) {
                unset($_ENV['ADMIN_EMAIL']);
            } else {
                $_ENV['ADMIN_EMAIL'] = $previousAdminEmail;
            }
        }
    }

    /** @test */
    public function a_non_admin_owner_cannot_transfer_ownership(): void
    {
        $pack = LanguagePack::factory()->create();
        $collaborator = User::factory()->create();
        Collaborator::create(['languagepack_id' => $pack->id, 'user_id' => $collaborator->id]);

        $this->actingAs($pack->owner)->post("/admin/languagepacks/{$pack->id}/owner/{$collaborator->id}")->assertForbidden();
        $this->assertEquals($pack->owner->id, $pack->fresh()->user_id);
    }

    /** @test */
    public function an_admin_cannot_transfer_ownership_to_a_non_collaborator(): void
    {
        $pack = LanguagePack::factory()->create();
        $admin = User::factory()->create();
        $otherUser = User::factory()->create();
        $previousAdminEmail = $_ENV['ADMIN_EMAIL'] ?? null;
        $_ENV['ADMIN_EMAIL'] = $admin->email;

        try {
            $this->actingAs($admin)->post("/admin/languagepacks/{$pack->id}/owner/{$otherUser->id}")->assertNotFound();
            $this->assertEquals($pack->owner->id, $pack->fresh()->user_id);
        } finally {
            if ($previousAdminEmail === null) {
                unset($_ENV['ADMIN_EMAIL']);
            } else {
                $_ENV['ADMIN_EMAIL'] = $previousAdminEmail;
            }
        }
    }
}
