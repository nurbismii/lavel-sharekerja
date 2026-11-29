<?php

namespace App\Http\Controllers;

use App\Models\CreditEntry;
use App\Models\Package;
use App\Models\Purchase;
use App\Models\User;
use App\Services\MidtransPayments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->company;

        return view('purchases.packages', [
            'packages' => Package::where('active', true)->orderBy('price')->get(),
            'freePackageClaimed' => $company && CreditEntry::where('operation_key', 'free-package:'.$company->id)->exists(),
            'paidOrdersAvailable' => $this->whatsappNumber() !== null,
        ]);
    }

    public function store(Request $request, Package $package): RedirectResponse
    {
        abort_unless($package->active && $request->user()->company?->canPublish(), 403, 'Perusahaan harus aktif dan terverifikasi.');
        if ($package->price == 0) {
            $claimed = DB::transaction(function () use ($request, $package): bool {
                $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $company = $user->company()->lockForUpdate()->firstOrFail();
                $package = Package::whereKey($package->id)->lockForUpdate()->firstOrFail();
                abort_unless($package->active && $package->price == 0 && $company->canPublish(), 403, 'Perusahaan harus aktif dan terverifikasi, dan paket gratis harus aktif.');
                $entry = CreditEntry::firstOrCreate(['operation_key' => 'free-package:'.$company->id], ['user_id' => $user->id, 'amount' => $package->credits, 'type' => 'FREE_PACKAGE', 'reason' => 'Klaim paket gratis '.$package->name]);
                if (! $entry->wasRecentlyCreated) {
                    return false;
                }
                $user->increment('credits', $package->credits);

                return true;
            }, 3);

            return to_route('packages')->with('success', $claimed ? 'Paket gratis berhasil diklaim. Kredit publikasi sudah ditambahkan.' : 'Perusahaan ini sudah pernah mengklaim paket gratis.');
        }
        $number = $this->whatsappNumber();
        if ($number === null) {
            return to_route('packages')->withErrors(['payment' => 'Pemesanan via WhatsApp belum tersedia. Silakan coba lagi nanti.']);
        }
        $purchase = DB::transaction(function () use ($request, $package): Purchase {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $company = $user->company()->lockForUpdate()->firstOrFail();
            $package = Package::whereKey($package->id)->lockForUpdate()->firstOrFail();
            abort_unless($package->active && $package->price > 0 && $company->canPublish(), 403, 'Perusahaan harus aktif dan terverifikasi, dan paket berbayar harus aktif.');

            $midtrans = Purchase::where('user_id', $user->id)->where('package_id', $package->id)
                ->where('provider', 'midtrans')->where('status', 'PENDING')
                ->where(fn ($query) => $query->whereNotNull('checkout_url')->orWhereNotNull('provider_id'))
                ->latest('id')->first();

            return $midtrans ?? Purchase::firstOrCreate(
                ['user_id' => $user->id, 'package_id' => $package->id, 'status' => 'PENDING', 'provider' => Purchase::PROVIDER_MANUAL],
                ['reference' => (string) Str::uuid(), 'package_name' => $package->name, 'amount' => $package->price, 'credits' => $package->credits],
            );
        }, 3);

        if ($purchase->provider === 'midtrans') {
            return to_route('purchases.show', $purchase)->withErrors(['payment' => 'Periksa invoice Midtrans ini sebelum membuat pesanan transfer untuk paket yang sama.']);
        }

        return redirect()->away($this->whatsappUrl($purchase, $number));
    }

    public function show(Request $request, Purchase $purchase): View
    {
        abort_unless($purchase->user_id === $request->user()->id || $request->user()->can('admin'), 403);

        $number = $this->whatsappNumber();
        $whatsappUrl = $number !== null && $purchase->status === 'PENDING' && $purchase->user_id === $request->user()->id
            ? $this->whatsappUrl($purchase, $number)
            : null;

        return view('purchases.show', compact('purchase', 'whatsappUrl'));
    }

    public function refresh(Request $request, Purchase $purchase, MidtransPayments $payments): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id || $request->user()->can('admin'), 403);
        abort_unless($purchase->provider === 'midtrans', 422, 'Pemeriksaan ini hanya berlaku untuk transaksi Midtrans.');
        try {
            $payments->reconcile($purchase);
        } catch (\Throwable $exception) {
            Log::warning('Midtrans request failed', ['purchase_id' => $purchase->id, 'type' => $exception::class]);

            return back()->withErrors(['payment' => 'Provider belum dapat dihubungi. Status tidak diubah.']);
        }

        return back()->with('success', 'Pemeriksaan status pembayaran selesai.');
    }

    public function webhook(Request $request, MidtransPayments $payments): JsonResponse
    {
        $data = $request->validate(['order_id' => 'required|uuid', 'status_code' => 'required|string|size:3', 'gross_amount' => ['required', 'string', 'max:30', 'regex:/\A[0-9]+(?:\.[0-9]{1,2})?\z/'], 'signature_key' => 'required|string|size:128']);
        $serverKey = config('services.midtrans.server_key');
        abort_unless(is_string($serverKey) && $serverKey !== '' && hash_equals(hash('sha512', $data['order_id'].$data['status_code'].$data['gross_amount'].$serverKey), $data['signature_key']), 401);
        $purchase = Purchase::where('provider', 'midtrans')->where('reference', $data['order_id'])->firstOrFail();
        // Query Midtrans so delayed notifications cannot overwrite newer payment state.
        try {
            if (! $payments->reconcile($purchase)) {
                return response()->json(['received' => false], 503);
            }
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Midtrans verification temporarily unavailable', ['purchase_id' => $purchase->id, 'type' => $exception::class]);

            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }

    private function whatsappNumber(): ?string
    {
        $number = config('sharekerja.payment_whatsapp_number');

        return is_string($number) && preg_match('/\A[1-9][0-9]{7,14}\z/', $number) ? $number : null;
    }

    private function whatsappUrl(Purchase $purchase, string $number): string
    {
        $message = "Halo Admin ShareKerja, mohon bantuan untuk pembayaran paket {$purchase->package_name} dengan nomor pesanan {$purchase->reference}.";

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }
}
