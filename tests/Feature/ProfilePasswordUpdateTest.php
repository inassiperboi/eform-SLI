<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfilePasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_with_plain_text_stored_password_can_change_password_without_bcrypt_exception(): void
    {
        $user = User::where('username', 'nicole.cv')->firstOrFail();

        // Simulate legacy/seeded plaintext password stored directly in DB
        DB::table('users')->where('id', $user->id)->update(['password' => 'nicole301017']);
        $user->refresh();

        $this->actingAs($user)
            ->from(route('profile.show'))
            ->put(route('profile.update'), [
                'phone' => '08126038572',
                'current_password' => 'nicole301017',
                'new_password' => 'nicole2026',
                'new_password_confirmation' => 'nicole2026',
            ])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertEquals('08126038572', $user->phone);
        $this->assertSame('nicole2026', $user->password);
    }

    public function test_user_with_bcrypt_password_and_wrong_current_password_gets_validation_error_not_500(): void
    {
        $user = User::where('username', 'nicole.cv')->firstOrFail();

        // First test Bcrypt-hashed password stored directly in DB
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('oldsecret123')]);
        $user->refresh();

        $this->actingAs($user)
            ->from(route('profile.show'))
            ->put(route('profile.update'), [
                'phone' => '08126038572',
                'current_password' => 'wrongpass',
                'new_password' => 'newsecret123',
                'new_password_confirmation' => 'newsecret123',
            ])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->from(route('profile.show'))
            ->put(route('profile.update'), [
                'phone' => '08126038572',
                'current_password' => 'oldsecret123',
                'new_password' => 'newsecret123',
                'new_password_confirmation' => 'newsecret123',
            ])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('success');
    }
}
