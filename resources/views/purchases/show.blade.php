@php
    $isAdmin = auth()->user()->can('admin');
    $usesWorkspace = $isAdmin || auth()->user()->can('recruiter');
    $manualPayment = $purchase->provider === \App\Models\Purchase::PROVIDER_MANUAL;
@endphp
@extends($usesWorkspace ? 'layouts.workspace' : 'layouts.app')
@section('title', 'Invoice '.$purchase->package_name.' — Sharekerjaid')
@section($usesWorkspace ? 'workspace-content' : 'content')
<div class="container section-space narrow">
    <a href="{{ $isAdmin ? route('admin', ['section' => 'transactions']) : route('dashboard').'#transactions' }}" class="text-link">← Kembali ke transaksi</a>
    <div class="panel mt-4">
        <div class="eyebrow">INVOICE SHAREKERJAID</div>
        <h1 class="h2">{{ $purchase->package_name }}</h1>
        <p class="small text-secondary text-break">Nomor pesanan {{ $purchase->reference }}</p>
        <x-status :value="$purchase->status" :label="$purchase->paymentStatusLabel()" />
        <dl class="job-facts mt-4">
            @if($isAdmin && $manualPayment)
                <dt>Rekruter</dt><dd>{{ $purchase->user->name }}</dd>
            @endif
            @if($manualPayment)
                <dt>Metode pembayaran</dt><dd>Transfer bank</dd>
            @endif
            <dt>Jumlah kredit</dt><dd>{{ $purchase->credits }}</dd>
            <dt>Total pembayaran</dt><dd class="h3">Rp {{ number_format($purchase->amount,0,',','.') }}</dd>
            <dt>Refund</dt><dd>{{ $purchase->refund_status }}</dd>
        </dl>

        @if($purchase->status === 'PAID')
            <div class="alert alert-success">Pembayaran terverifikasi. Riwayat kredit tersedia di dashboard.</div>
        @elseif($manualPayment)
            @if($purchase->status === 'PENDING' && $isAdmin)
                <h2 class="h5">Verifikasi transfer</h2>
                <p>Cocokkan nominal dan referensi dengan mutasi rekening penerima sebelum mengonfirmasi.</p>
                <form action="{{ route('admin.purchases.confirm', $purchase) }}" method="post">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="transfer-amount">Nominal pada mutasi rekening (Rp)</label>
                        <input class="form-control @error('transfer_amount') is-invalid @enderror" type="number" id="transfer-amount" name="transfer_amount" min="1" step="1" inputmode="numeric" value="{{ old('transfer_amount') }}" @error('transfer_amount') aria-invalid="true" aria-describedby="transfer-amount-error" @enderror required>
                        @error('transfer_amount')<div class="invalid-feedback" id="transfer-amount-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="transfer-reference">Referensi transfer</label>
                        <input class="form-control @error('transfer_reference') is-invalid @enderror" id="transfer-reference" name="transfer_reference" maxlength="100" value="{{ old('transfer_reference') }}" @error('transfer_reference') aria-invalid="true" aria-describedby="transfer-reference-error" @enderror required>
                        @error('transfer_reference')<div class="invalid-feedback" id="transfer-reference-error">{{ $message }}</div>@enderror
                    </div>
                    <button class="btn btn-primary">Konfirmasi pembayaran</button>
                </form>
            @elseif($purchase->status === 'PENDING')
                @if($whatsappUrl)
                    <p>Hubungi admin via WhatsApp untuk mendapatkan instruksi transfer. Kirim bukti transfer di chat yang sama. Kredit tersedia setelah admin mengonfirmasi pembayaran.</p>
                    <a href="{{ $whatsappUrl }}" class="btn btn-primary" rel="noopener noreferrer">Hubungi admin via WhatsApp ↗</a>
                @else
                    <p class="alert alert-info">Nomor WhatsApp pembayaran belum tersedia. Silakan periksa kembali halaman ini nanti.</p>
                @endif
            @endif
        @elseif($purchase->provider !== 'midtrans')
            <div class="alert alert-info">Transaksi ini dibuat sebelum perpindahan ke Midtrans. Hubungi admin dengan nomor referensi di atas untuk pemeriksaan.</div>
        @else
            @unless(config('services.midtrans.is_production'))
                <div class="alert alert-info">Mode Sandbox Midtrans: gunakan metode pembayaran uji coba.</div>
            @endunless
            @if($purchase->status === 'PENDING')
                @if($purchase->checkout_url)
                    <a href="{{ $purchase->checkout_url }}" class="btn btn-primary" rel="noopener">Lanjutkan pembayaran di Midtrans ↗</a>
                @else
                    <div class="alert alert-info">Periksa status pembayaran atau hubungi admin dengan nomor pesanan di atas.</div>
                @endif
            @elseif($purchase->status === 'EXPIRED')
                <div class="alert alert-warning">Pembayaran kedaluwarsa. Periksa status jika Anda sudah membayar, atau pilih paket untuk membuat transaksi baru.</div>
            @elseif($purchase->status === 'FAILED')
                <div class="alert alert-warning">Pembayaran gagal atau dibatalkan. Periksa status jika Anda sudah membayar sebelum membuat transaksi baru.</div>
            @endif
            <form action="{{ route('purchases.refresh',$purchase) }}" method="post" class="mt-3">
                @csrf
                <button class="btn btn-outline-primary">Periksa status</button>
                @if($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" class="btn btn-link" rel="noopener noreferrer">Tanya admin via WhatsApp</a>
                @endif
            </form>
            <p class="small text-secondary mt-3">Kredit hanya ditambahkan setelah pembayaran diverifikasi di server.</p>
        @endif
    </div>
</div>
@endsection

