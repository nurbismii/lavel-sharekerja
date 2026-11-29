<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Package;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManualPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sharekerja.payment_whatsapp_number' => '6280000000000', 'services.midtrans.server_key' => null, 'services.midtrans.merchant_id' => null]);
        Http::preventStrayRequests();
    }

    private function account(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role]));
        if ($role === Role::RECRUITER) {
            Company::factory()->create(['owner_user_id' => $user->id]);
        }

        return $user;
    }

    private function package(): Package
    {
        return Package::create(['name' => 'Paket Riset & Rekrutmen', 'price' => 100000, 'credits' => 3, 'active' => true]);
    }

    public function test_whatsapp_order_is_reused_and_credit_is_granted_once_on_admin_confirmation(): void
    {
        $recruiter = $this->account(Role::RECRUITER);
        $admin = $this->account(Role::ADMIN);
        $package = $this->package();
        $this->actingAs($recruiter)->get(route('packages'))->assertOk()->assertSee('Pesan via WhatsApp')->assertDontSee('Beli melalui Midtrans');
        $response = $this->post(route('purchases.store', $package), ['amount' => 1, 'credits' => 99, 'user_id' => $admin->id])
            ->assertRedirectContains('https://wa.me/6280000000000?text=');
        $purchase = Purchase::sole();
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'user_id' => $recruiter->id, 'amount' => 100000, 'credits' => 3, 'status' => 'PENDING', 'provider' => Purchase::PROVIDER_MANUAL]);
        $whatsappUrl = $response->headers->get('Location');
        parse_str(parse_url($whatsappUrl, PHP_URL_QUERY), $query);
        $this->assertStringContainsString($purchase->reference, $query['text']);
        $this->assertStringContainsString($package->name, $query['text']);
        $this->post(route('purchases.store', $package))->assertRedirect($whatsappUrl);
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('credit_entries', 0);

        $invoice = route('purchases.show', $purchase);
        $confirmation = route('admin.purchases.confirm', $purchase);
        $this->get(route('dashboard'))->assertOk()->assertSee('Menunggu pembayaran')->assertSee($invoice);
        $this->get($invoice)->assertOk()->assertSee('Transfer bank')->assertSee($whatsappUrl)->assertDontSee($confirmation);
        $this->post($confirmation)->assertForbidden();
        $this->actingAs($this->account(Role::RECRUITER))->get($invoice)->assertForbidden();

        $this->actingAs($admin)->get(route('admin', ['section' => 'transactions', 'reference' => $purchase->reference]))
            ->assertOk()->assertSee($invoice)->assertSee('Periksa dan konfirmasi pembayaran');
        $this->get($invoice)->assertOk()->assertSee($confirmation)->assertSee('Nominal pada mutasi rekening');

        $this->from($invoice)->post($confirmation, ['transfer_amount' => '99000', 'transfer_reference' => 'TRANSFER-001'])
            ->assertRedirect($invoice)->assertSessionHasErrors('transfer_amount')->assertSessionHasInput('transfer_reference', 'TRANSFER-001');
        $this->assertSame('PENDING', $purchase->fresh()->status);
        $this->assertDatabaseCount('credit_entries', 0);

        $data = ['transfer_amount' => '100000', 'transfer_reference' => 'TRANSFER-001'];
        $this->post($confirmation, $data)->assertRedirect($invoice)->assertSessionHasNoErrors();
        $this->post($confirmation, $data)->assertRedirect($invoice)->assertSessionHas('success', 'Pesanan ini sudah lunas.');
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'status' => 'PAID', 'provider_id' => 'manual:TRANSFER-001']);
        $this->assertNotNull($purchase->fresh()->paid_at);
        $this->assertSame(3, $recruiter->fresh()->credits);
        $this->assertDatabaseCount('credit_entries', 1);
        $this->assertDatabaseHas('credit_entries', ['user_id' => $recruiter->id, 'amount' => 3, 'operation_key' => 'purchase:'.$purchase->id]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'purchase.confirm-manual', 'subject' => 'purchase:'.$purchase->id]);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->artisan('credits:audit')->assertSuccessful();
        $this->actingAs($recruiter)->get($invoice)->assertOk()->assertSee('Lunas')->assertDontSee('Hubungi admin via WhatsApp');
        Http::assertNothingSent();
    }

    public function test_the_same_bank_reference_cannot_be_used_for_another_order(): void
    {
        $package = $this->package();
        $buyer = $this->account(Role::RECRUITER);
        $otherBuyer = $this->account(Role::RECRUITER);
        $this->actingAs($buyer)->post(route('purchases.store', $package))->assertRedirect();
        $this->actingAs($otherBuyer)->post(route('purchases.store', $package))->assertRedirect();
        $first = Purchase::where('user_id', $buyer->id)->sole();
        $second = Purchase::where('user_id', $otherBuyer->id)->sole();
        $admin = $this->account(Role::ADMIN);

        $this->actingAs($admin)->post(route('admin.purchases.confirm', $first), ['transfer_amount' => 100000, 'transfer_reference' => 'Bank Ref-002'])
            ->assertSessionHasNoErrors();
        $this->from(route('purchases.show', $second))->post(route('admin.purchases.confirm', $second), ['transfer_amount' => 100000, 'transfer_reference' => ' bank  ref-002 '])
            ->assertSessionHasErrors('transfer_reference');
        $this->assertSame('PENDING', $second->fresh()->status);
        $this->assertSame(0, $otherBuyer->fresh()->credits);
        $this->assertDatabaseCount('credit_entries', 1);
        $this->get(route('admin', ['section' => 'transactions', 'reference' => $second->reference]))
            ->assertOk()->assertSee($second->reference)->assertDontSee($first->reference);
    }

    public function test_unconfigured_whatsapp_does_not_create_an_unpayable_order(): void
    {
        config(['sharekerja.payment_whatsapp_number' => null]);
        $package = $this->package();
        $this->actingAs($this->account(Role::RECRUITER))->get(route('packages'))->assertOk()
            ->assertSee('Pemesanan via WhatsApp belum tersedia')->assertDontSee(route('purchases.store', $package));
        $this->post(route('purchases.store', $package))->assertRedirect(route('packages'))->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_admin_cannot_manually_confirm_a_midtrans_order(): void
    {
        $package = $this->package();
        $recruiter = $this->account(Role::RECRUITER);
        $purchase = Purchase::create(['reference' => (string) Str::uuid(), 'user_id' => $recruiter->id, 'package_id' => $package->id, 'package_name' => $package->name, 'amount' => $package->price, 'credits' => $package->credits, 'provider' => 'midtrans']);
        $this->actingAs($this->account(Role::ADMIN))->post(route('admin.purchases.confirm', $purchase), ['transfer_amount' => 100000, 'transfer_reference' => 'TRANSFER-003'])->assertUnprocessable();
        $this->assertSame('PENDING', $purchase->fresh()->status);
        $this->assertDatabaseCount('credit_entries', 0);
    }
}
