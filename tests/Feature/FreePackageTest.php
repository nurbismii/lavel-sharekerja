<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Package;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FreePackageTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

        return $user;
    }

    /**
     * @return array<string, array{int}>
     */
    public static function allowedPrices(): array
    {
        return ['free' => [0], 'minimum paid price' => [10000]];
    }

    #[DataProvider('allowedPrices')]
    public function test_admin_can_create_free_and_paid_packages(int $price): void
    {
        $admin = $this->account(Role::ADMIN);

        $this->actingAs($admin)->from(route('admin', ['section' => 'packages']))
            ->post(route('admin.packages'), ['name' => 'Paket uji', 'price' => (string) $price, 'credits' => 1, 'description' => 'Publikasi lowongan', 'active' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin', ['section' => 'packages']));

        $this->assertDatabaseHas('packages', ['name' => 'Paket uji', 'price' => $price, 'credits' => 1, 'active' => true]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'package.create', 'subject' => 'package', 'reason' => 'Paket uji']);
        $this->get(route('admin', ['section' => 'packages']))->assertSee('min="0"', false)
            ->assertSee('Isi 0 untuk paket gratis');
    }

    /**
     * @return array<string, array{int|float}>
     */
    public static function invalidPrices(): array
    {
        return ['negative' => [-1], 'below paid minimum' => [9999], 'fractional' => [0.5]];
    }

    #[DataProvider('invalidPrices')]
    public function test_invalid_package_prices_preserve_the_admin_input(int|float $price): void
    {
        $this->actingAs($this->account(Role::ADMIN));

        $this->from(route('admin', ['section' => 'packages']))->post(route('admin.packages'), ['name' => 'Paket uji', 'price' => $price, 'credits' => 1, 'active' => '1'])
            ->assertRedirect(route('admin', ['section' => 'packages']))->assertSessionHasErrors('price')
            ->assertSessionHasInput('name', 'Paket uji')->assertSessionHasInput('price', $price);

        $this->assertDatabaseCount('packages', 0);
    }

    public function test_free_package_grants_credits_once_without_midtrans(): void
    {
        config(['services.midtrans.server_key' => null, 'services.midtrans.merchant_id' => null, 'sharekerja.payment_whatsapp_number' => '6280000000000']);
        Http::preventStrayRequests();
        $recruiter = $this->account(Role::RECRUITER);
        Company::factory()->create(['owner_user_id' => $recruiter->id]);
        $otherUser = User::factory()->create();
        $package = Package::create(['name' => 'Free', 'price' => 0, 'credits' => 1, 'active' => true]);
        $replacement = Package::create(['name' => 'Free baru', 'price' => 0, 'credits' => 5, 'active' => true]);
        $paid = Package::create(['name' => 'Starter', 'price' => 49000, 'credits' => 1, 'active' => true]);
        $this->actingAs($recruiter)->get(route('packages'))->assertSee('Klaim gratis')->assertSee('Satu kali per perusahaan');

        $this->post(route('purchases.store', $package), ['price' => 10000, 'credits' => 999, 'user_id' => $otherUser->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('packages'));
        $this->post(route('purchases.store', $package))->assertSessionHasNoErrors()->assertRedirect(route('packages'));
        $this->post(route('purchases.store', $replacement))->assertSessionHasNoErrors()->assertRedirect(route('packages'));

        $this->assertDatabaseHas('users', ['id' => $recruiter->id, 'credits' => 1, 'reserved_credits' => 0]);
        $this->assertDatabaseHas('users', ['id' => $otherUser->id, 'credits' => 0]);
        $this->assertDatabaseCount('credit_entries', 1);
        $this->assertDatabaseHas('credit_entries', ['user_id' => $recruiter->id, 'amount' => 1, 'reason' => 'Klaim paket gratis Free']);
        $this->assertDatabaseCount('purchases', 0);
        $this->get(route('packages'))->assertSee('Sudah diklaim')->assertDontSee('Klaim gratis')
            ->assertDontSee('action="'.route('purchases.store', $package).'"', false)
            ->assertSee('action="'.route('purchases.store', $paid).'"', false)->assertSee('Pesan via WhatsApp');
        $this->get(route('dashboard'))->assertSee('Klaim paket gratis Free');
        $this->artisan('credits:audit')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_each_verified_company_can_claim_the_free_package(): void
    {
        Http::preventStrayRequests();
        $package = Package::create(['name' => 'Free', 'price' => 0, 'credits' => 1, 'active' => true]);
        $first = $this->account(Role::RECRUITER);
        Company::factory()->create(['owner_user_id' => $first->id]);
        $second = $this->account(Role::RECRUITER);
        Company::factory()->create(['owner_user_id' => $second->id]);

        $this->actingAs($first)->post(route('purchases.store', $package))->assertSessionHasNoErrors();
        $this->actingAs($second)->post(route('purchases.store', $package))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $first->id, 'credits' => 1]);
        $this->assertDatabaseHas('users', ['id' => $second->id, 'credits' => 1]);
        $this->assertDatabaseCount('credit_entries', 2);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{bool, string, string, string}>
     */
    public static function blockedClaims(): array
    {
        return [
            'inactive package' => [false, 'VERIFIED', 'ACTIVE', 'ACTIVE'],
            'pending verification' => [true, 'PENDING', 'ACTIVE', 'ACTIVE'],
            'rejected company' => [true, 'REJECTED', 'ACTIVE', 'ACTIVE'],
            'suspended company' => [true, 'VERIFIED', 'SUSPENDED', 'ACTIVE'],
            'suspended user' => [true, 'VERIFIED', 'ACTIVE', 'SUSPENDED'],
        ];
    }

    #[DataProvider('blockedClaims')]
    public function test_ineligible_free_claims_are_forbidden(bool $active, string $verification, string $companyStatus, string $userStatus): void
    {
        Http::preventStrayRequests();
        $recruiter = $this->account(Role::RECRUITER);
        $recruiter->forceFill(['status' => $userStatus])->save();
        Company::factory()->create(['owner_user_id' => $recruiter->id, 'verification_status' => $verification, 'status' => $companyStatus]);
        $package = Package::create(['name' => 'Free', 'price' => 0, 'credits' => 1, 'active' => $active]);

        $this->actingAs($recruiter)->post(route('purchases.store', $package))->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $recruiter->id, 'credits' => 0]);
        $this->assertDatabaseCount('credit_entries', 0);
        Http::assertNothingSent();
    }

    public function test_free_claim_requires_login_recruiter_role_and_a_company(): void
    {
        Http::preventStrayRequests();
        $package = Package::create(['name' => 'Free', 'price' => 0, 'credits' => 1, 'active' => true]);

        $this->post(route('purchases.store', $package))->assertRedirect(route('login'));
        $this->actingAs($this->account(Role::SEEKER))->post(route('purchases.store', $package))->assertForbidden();
        $this->actingAs($this->account(Role::RECRUITER))->post(route('purchases.store', $package))->assertForbidden();

        $this->assertDatabaseCount('credit_entries', 0);
        Http::assertNothingSent();
    }
}
