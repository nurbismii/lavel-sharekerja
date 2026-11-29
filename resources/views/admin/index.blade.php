@extends('layouts.workspace')
@section('title', 'Dashboard admin — Sharekerjaid')
@section('workspace-content')
<div class="container section-space">
<div class="workspace-page-heading"><div><div class="eyebrow">KONTROL PLATFORM</div><h1>Dashboard admin</h1><p>Kelola kualitas lowongan dan aktivitas platform.</p></div><a href="{{ route('jobs.index') }}" class="btn btn-outline-primary">Lihat situs <x-workspace-icon name="arrow" /></a></div>
<div class="row g-3 mb-4 workspace-stats">
<div class="col-md-4"><div class="stat-card"><div class="stat-heading"><span>Pembayaran terkonfirmasi</span><x-workspace-icon name="credit" /></div><strong class="stat-currency">Rp {{ number_format($received,0,',','.') }}</strong><small>Total penerimaan seluruh periode</small></div></div>
<div class="col-md-4"><div class="stat-card"><div class="stat-heading"><span>Refund terkonfirmasi</span><x-workspace-icon name="clock" /></div><strong class="stat-currency">Rp {{ number_format($refunded,0,',','.') }}</strong><small>Bersih: Rp {{ number_format($received-$refunded,0,',','.') }}</small></div></div>
<div class="col-md-4"><div class="stat-card"><div class="stat-heading"><span>Perusahaan menunggu</span><x-workspace-icon name="building" /></div><strong>{{ $companies->total() }}</strong><a href="{{ route('admin', ['section'=>'verification']) }}" class="stat-link">Tinjau verifikasi →</a></div></div>
</div>
@if($section === 'verification')<section id="verification" class="panel mb-4"><div class="workspace-panel-heading"><div><h2>Verifikasi perusahaan</h2><p>Tinjau identitas perusahaan sebelum memberikan akses publikasi.</p></div><span class="count-badge">{{ $companies->total() }} menunggu</span></div>@forelse($companies as $company)<div class="review-item"><h3 class="h5">{{ $company->name }}</h3><p>{{ $company->industry }} · {{ $company->location }}<br>{{ $company->owner->name }} / {{ $company->position }} · {{ $company->email }} · {{ $company->phone }}</p><p class="prose">{{ $company->description }}</p>@if($company->website)<p>{{ $company->website }}</p>@endif<form method="post" action="{{ route('admin.verify',$company) }}" class="row g-2">@csrf<div class="col-md-6"><input name="reason" class="form-control" placeholder="Catatan / bukti pemeriksaan" aria-label="Alasan verifikasi" required maxlength="1000"></div><div class="col-md-3"><select name="status" class="form-select" aria-label="Hasil verifikasi"><option value="VERIFIED">Setujui</option><option value="REJECTED">Tolak</option></select></div><div class="col-md-3"><button class="btn btn-primary">Simpan keputusan</button></div></form></div>@empty<p class="text-secondary">Tidak ada perusahaan menunggu verifikasi.</p>@endforelse{{ $companies->withQueryString()->links() }}</section>@endif
@if($section === 'moderation')<section id="moderation" class="panel mb-4"><div class="workspace-panel-heading"><div><h2>Moderasi lowongan</h2><p>Buka detail lowongan, periksa isinya, lalu pilih tindakan.</p></div><span class="count-badge">{{ $jobs->total() }} lowongan</span></div>@forelse($jobs as $job)<details class="review-item"><summary><strong>{{ $job->title }}</strong> · {{ $job->company->name }} <x-status :value="$job->status" /></summary><div class="mt-3"><p>{{ $job->category }} · {{ $job->location }} · {{ $job->employment_type }} · {{ $job->method }}<br>Batas lamaran: {{ $job->deadline?->timezone(config('sharekerja.timezone'))->format('d M Y, H:i') ?? 'Belum diisi' }} ({{ config('sharekerja.timezone') }})<br>Gaji input: {{ $job->salary_min }} – {{ $job->salary_max }} ({{ $job->salary_visible ? 'publik' : 'privat' }})</p><p class="prose">{{ $job->description }}</p><p class="prose">{{ $job->qualifications }}</p>@if($job->external_url)<p class="text-break">Tujuan external: {{ $job->external_url }}</p>@endif<form action="{{ route('admin.jobs',$job) }}" method="post" class="row g-2">@csrf<div class="col-md-6"><input name="reason" class="form-control" aria-label="Alasan moderasi" placeholder="Alasan review / penangguhan" maxlength="1000"></div><div class="col-md-3"><select name="action" class="form-select" aria-label="Tindakan">@if($job->status === 'WAITING_APPROVAL')<option value="approve">Setujui & terbitkan</option><option value="reject">Tolak</option>@endif @if($job->status === 'SUSPENDED')<option value="restore">Pulihkan setelah review</option>@else<option value="suspend">Tangguhkan</option>@endif</select></div><div class="col-md-3"><button class="btn btn-primary">Proses</button></div></form></div></details>@empty<p class="text-secondary">Belum ada lowongan untuk dimoderasi.</p>@endforelse{{ $jobs->withQueryString()->links() }}</section>@endif
@if($section === 'packages')<section id="packages" class="panel mb-4"><h2 class="h4">Paket publikasi</h2><p class="text-secondary">Harga total dalam rupiah. Satu kredit untuk satu publikasi. Untuk mengubah harga, nonaktifkan paket lama dan buat paket baru. Paket gratis hanya dapat diklaim satu kali per perusahaan terverifikasi.</p>@foreach($packages as $package)<div class="d-flex justify-content-between align-items-center border-bottom py-3"><span>{{ $package->name }} · Rp {{ number_format($package->price,0,',','.') }} · {{ $package->credits }} kredit</span><form action="{{ route('admin.packages.toggle',$package) }}" method="post">@csrf<button class="btn btn-sm btn-outline-primary">{{ $package->active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form></div>@endforeach<details class="mt-3" @if($errors->any()) open @endif><summary>Buat paket baru</summary><form action="{{ route('admin.packages') }}" method="post" class="mt-3">@csrf<div class="row"><div class="col-md-4"><x-field name="name" label="Nama paket" required /></div><div class="col-md-4"><x-field name="price" label="Total harga (Rp)" type="number" min="0" max="100000000" step="1" aria-describedby="package-price-help" required /><p id="package-price-help" class="form-text">Isi 0 untuk paket gratis; paket berbayar minimal Rp10.000.</p></div><div class="col-md-4"><x-field name="credits" label="Jumlah kredit" type="number" min="1" max="1000" required /></div></div><x-field name="description" label="Deskripsi" type="textarea" maxlength="500" /><x-field name="active" label="Status penjualan" :options="['0'=>'Draft / nonaktif','1'=>'Aktif']" /><button class="btn btn-primary">Buat paket</button></form></details></section>@endif
@if($section === 'transactions')
<section id="transactions" class="panel mb-4">
    <div class="workspace-panel-heading">
        <div><h2>Transaksi dan refund</h2><p>Periksa invoice, konfirmasi transfer, dan catat pengembalian dana.</p></div>
        <span class="count-badge">{{ $purchases->total() }} transaksi</span>
    </div>
    <form action="{{ route('admin') }}" method="get" class="mb-3">
        <input type="hidden" name="section" value="transactions">
        <label for="transaction-reference" class="form-label">Nomor pesanan</label>
        <div class="d-flex flex-wrap gap-2">
            <input id="transaction-reference" name="reference" class="form-control flex-grow-1 w-auto" value="{{ $reference }}" maxlength="36">
            <button class="btn btn-outline-primary">Cari transaksi</button>
            @if($reference !== '')
                <a href="{{ route('admin', ['section' => 'transactions']) }}" class="btn btn-link">Lihat semua</a>
            @endif
        </div>
    </form>
    @forelse($purchases as $purchase)
        @php($manualPayment = $purchase->provider === \App\Models\Purchase::PROVIDER_MANUAL)
        <details class="review-item">
            <summary>
                {{ $purchase->user->name }} · {{ $purchase->package_name }} · Rp {{ number_format($purchase->amount,0,',','.') }}
                <x-status :value="$purchase->status" :label="$purchase->paymentStatusLabel()" />
            </summary>
            <p class="small text-secondary text-break mt-3 mb-1">Nomor pesanan {{ $purchase->reference }}</p>
            <p>
                <a href="{{ route('purchases.show', $purchase) }}">{{ $manualPayment && $purchase->status === 'PENDING' ? 'Periksa dan konfirmasi pembayaran' : 'Lihat invoice / periksa status' }}</a>
                @if($manualPayment) · Transfer bank @endif
                · Refund {{ $purchase->refund_status }}
            </p>
            @if($purchase->status === 'PAID' && $purchase->refund_status !== 'SUCCEEDED')
                @php($refundChannel = $manualPayment ? 'transfer bank' : 'Midtrans')
                <form method="post" action="{{ route('admin.refund', $purchase) }}">
                    @csrf
                    <p class="small text-secondary">Tahan kredit sebelum mengembalikan dana. Konfirmasi setelah memeriksa pengembalian melalui {{ $refundChannel }}.</p>
                    <select name="action" class="form-select mb-2" aria-label="Tindakan refund">
                        @if($purchase->refund_status === 'PENDING')
                            <option value="success">Konfirmasi pengembalian berhasil</option>
                            <option value="failed">Konfirmasi pengembalian gagal</option>
                        @else
                            <option value="hold">Tahan kredit untuk refund</option>
                        @endif
                    </select>
                    <input class="form-control mb-2" name="reference" placeholder="Referensi refund (wajib jika berhasil)" aria-label="Referensi refund">
                    <input class="form-control mb-2" name="reason" placeholder="Alasan dan catatan pemeriksaan" aria-label="Alasan refund" required>
                    <button class="btn btn-outline-danger">Catat proses refund</button>
                </form>
            @endif
        </details>
    @empty
        <p class="text-secondary">{{ $reference !== '' ? 'Transaksi dengan nomor pesanan tersebut tidak ditemukan.' : 'Belum ada transaksi.' }}</p>
    @endforelse
    {{ $purchases->withQueryString()->links() }}
</section>
@endif
@if($section === 'users')<section id="users" class="panel mb-4"><div class="workspace-panel-heading"><div><h2>Pengguna</h2><p>Kelola akses akun dengan mencatat alasan setiap perubahan.</p></div><span class="count-badge">{{ $users->total() }} akun</span></div><div class="table-responsive"><table class="table align-middle workspace-table"><thead><tr><th>Akun</th><th>Role</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>@foreach($users as $user)<tr><td>{{ $user->name }}<br><small>{{ $user->email }}</small></td><td>{{ $user->roles->pluck('name')->join(', ') }}</td><td><x-status :value="$user->status" /></td><td>@unless($user->hasRole('SUPER_ADMIN') || $user->id === auth()->id())<form action="{{ route('admin.users',$user) }}" method="post" class="d-flex gap-2">@csrf<input type="hidden" name="status" value="{{ $user->status === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE' }}"><input name="reason" aria-label="Alasan perubahan status akun" class="form-control form-control-sm" required placeholder="Alasan"><button class="btn btn-sm btn-outline-danger">{{ $user->status === 'ACTIVE' ? 'Suspend' : 'Aktifkan' }}</button></form>@endunless</td></tr>@endforeach</tbody></table></div>{{ $users->withQueryString()->links() }}</section>@endif
@if($section === 'reports')<section id="reports" class="panel mb-4"><div class="workspace-panel-heading"><div><h2>Laporan lowongan</h2><p>Tindak lanjuti laporan pengguna dan catat hasil pemeriksaan.</p></div><span class="count-badge">{{ $reports->total() }} terbuka</span></div>@forelse($reports as $report)<div class="review-item"><strong>Lowongan #{{ $report->job_posting_id }} · {{ $report->reason }}</strong><p>{{ $report->details }}</p><form action="{{ route('admin.reports',$report) }}" method="post" class="d-flex gap-2">@csrf<select name="status" class="form-select" aria-label="Status laporan"><option>IN_REVIEW</option><option>RESOLVED</option><option>DISMISSED</option></select><input name="reason" class="form-control" aria-label="Alasan hasil laporan" placeholder="Alasan" required><button class="btn btn-primary">Simpan</button></form></div>@empty<p class="text-secondary">Tidak ada laporan terbuka.</p>@endforelse{{ $reports->withQueryString()->links() }}</section>@endif
@if($section === 'subscribers')<section id="subscribers" class="panel mb-4"><h2 class="h4">Subscriber email</h2><p class="small text-secondary">Gunakan suppression untuk hard bounce/complaint yang telah diverifikasi. Pelepasan suppression tidak mengaktifkan langganan yang sudah dihentikan pengguna.</p><div class="table-responsive"><table class="table align-middle workspace-table"><thead><tr><th>Email</th><th>Langganan</th><th>Pengiriman</th><th>Tindakan</th></tr></thead><tbody>@forelse($subscribers as $subscription)<tr><td>{{ $subscription->user->email }}</td><td>{{ $subscription->active ? 'Aktif' : 'Nonaktif' }}</td><td>{{ $subscription->suppressed ? 'Diblokir' : 'Diizinkan' }}</td><td><form action="{{ route('admin.subscribers',$subscription) }}" method="post" class="d-flex gap-2">@csrf<input type="hidden" name="suppressed" value="{{ $subscription->suppressed ? '0' : '1' }}"><input name="reason" class="form-control form-control-sm" aria-label="Alasan suppression" required placeholder="Alasan / referensi provider"><button class="btn btn-sm btn-outline-primary">{{ $subscription->suppressed ? 'Lepas blokir' : 'Blokir kiriman' }}</button></form></td></tr>@empty<tr><td colspan="4">Belum ada subscriber.</td></tr>@endforelse</tbody></table></div>{{ $subscribers->withQueryString()->links() }}</section>@endif
@if($section === 'audit')<section id="audit" class="panel"><div class="workspace-panel-heading"><div><h2>Audit dan pengiriman email</h2><p>Jejak perubahan dan kondisi proses otomatis platform.</p></div></div><div class="workspace-system-status"><div><span>Antrean proses</span><strong>{{ $backlog }} tugas</strong></div><div><span>Pemeliharaan terakhir</span><strong>{{ $heartbeat ?? 'Belum berjalan' }}</strong></div></div><p class="small text-secondary">@forelse($mailStats as $status=>$count){{ $status }}: {{ $count }} · @empty Belum ada pengiriman.@endforelse</p><div class="table-responsive"><table class="table small"><thead><tr><th>Waktu</th><th>Actor</th><th>Aksi</th><th>Objek</th><th>Alasan</th></tr></thead><tbody>@foreach($logs as $log)<tr><td>{{ $log->created_at }}</td><td>{{ $log->user_id }}</td><td>{{ $log->action }}</td><td>{{ $log->subject }}</td><td>{{ $log->reason }}</td></tr>@endforeach</tbody></table></div>{{ $logs->withQueryString()->links() }}</section>@endif
</div>
@endsection
