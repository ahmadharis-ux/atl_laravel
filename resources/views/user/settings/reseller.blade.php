@extends('layouts.app')

@section('title', 'Akses API - Atlantic Pedia Tab')

@section('content')
@php($discountLabel = rtrim(rtrim(number_format($discountPercent, 2, ',', '.'), '0'), ',').'%')
<div class="d-flex flex-column gap-4">
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('settings.index') }}" class="ap-icon-btn" data-tip="Kembali"><span class="ms ms-md">arrow_back</span></a>
        <div>
            <h1 class="fw-bold fs-4 m-0">Akses API</h1>
            <p class="tx-mute fs-12 m-0">Pesan produk Atlantic Pedia otomatis dari website atau aplikasimu.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="card-ap r-card p-3 d-flex align-items-center gap-2 bg-mint-l" role="status" aria-live="polite">
            <span class="ms tx-mintt">check_circle</span>
            <span class="fw-semibold fs-12">{{ session('status') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="card-ap r-card p-3 d-flex align-items-center gap-2 bg-errc-l" role="alert" aria-live="assertive">
            <span class="ms tx-err">error</span>
            <span class="fw-semibold fs-12 tx-err">{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="card-ap r-card p-3 d-flex align-items-center gap-2 bg-errc-l" role="alert" aria-live="assertive">
            <span class="ms tx-err">error</span>
            <span class="fw-semibold fs-12 tx-err">{{ $errors->all()[0] }}</span>
        </div>
    @endif

    @if (! $user->is_reseller)

        @if ($user->reseller_status === 'pending')
            <x-ui.card title="Permohonan Sedang Ditinjau">
                <div class="d-flex align-items-start gap-2">
                    <span class="ms tx-gold">pending</span>
                    <p class="fs-12 mb-0">Data dan persetujuan ketentuan sudah diterima. Akses API akan tersedia setelah admin menyetujui permohonan.</p>
                </div>
                <p class="fs-11 tx-mute mt-2 mb-0">Dikirim {{ $user->reseller_terms_accepted_at?->locale('id')->translatedFormat('d M Y, H:i') }} · Ketentuan versi {{ $user->reseller_terms_version }}</p>
            </x-ui.card>
        @elseif ($user->reseller_status === 'suspended')
            <x-ui.card title="Akses API Ditangguhkan">
                <p class="fs-12 mb-1">Akses API dinonaktifkan sementara. Riwayat transaksi tetap tersimpan.</p>
                @if ($user->reseller_status_reason)
                    <p class="fs-12 tx-err mb-0"><span class="fw-semibold">Alasan:</span> {{ $user->reseller_status_reason }}</p>
                @endif
            </x-ui.card>
        @elseif ($user->reseller_status === 'rejected')
            <x-ui.card title="Permohonan Belum Disetujui">
                <p class="fs-12 mb-1">Kamu dapat memperbarui data dan mengirim permohonan kembali.</p>
                @if ($user->reseller_status_reason)
                    <p class="fs-12 tx-err mb-0"><span class="fw-semibold">Catatan admin:</span> {{ $user->reseller_status_reason }}</p>
                @endif
            </x-ui.card>
        @endif

        @if (! in_array($user->reseller_status, ['pending', 'suspended'], true))
            <x-ui.card title="Ajukan Akses API">
                <p class="fs-13 mb-3">
                    Ajukan akses API untuk memesan produk Atlantic Pedia secara otomatis dari website atau aplikasimu.
                    Harga mengikuti level akunmu: saat ini <span class="fw-semibold">{{ $tier->label() }}</span>
                    dengan diskon <span class="fw-semibold">{{ $discountLabel }}</span> dari harga jual.
                </p>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <div class="card-ap r-sm p-3 h-100">
                            <span class="ibox ibox-48 bg-mint-l tx-mintt mb-2">{{ $discountLabel }}</span>
                            <div class="fw-semibold fs-12">Harga Sesuai Level</div>
                            <div class="tx-mute fs-11">Diskon naik seiring level akun (Silver, Gold, Platinum) dari poin transaksi.</div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="card-ap r-sm p-3 h-100">
                            <span class="ibox ibox-48 bg-sky-l tx-navy mb-2"><span class="ms">api</span></span>
                            <div class="fw-semibold fs-12">Akses API & API Key</div>
                            <div class="tx-mute fs-11">API key dibuat setelah permohonan disetujui.</div>
                        </div>
                    </div>
                </div>

                <div class="card-ap r-card p-3 mb-3 bg-sky-l">
                    <h2 class="fw-semibold fs-13 mb-2">Aturan penting sebelum aktivasi</h2>
                    <ul class="fs-12 tx-mute mb-2 ps-3">
                        <li>Pesanan melalui API dibayar dari saldo akun dengan harga sesuai level akun.</li>
                        <li>Menonaktifkan akses API mencabut API key serta menutup akses API untuk pesanan baru.</li>
                        <li>Domain/website wajib diisi untuk integrasi API.</li>
                        <li>IP server bersifat opsional. Jika diisi, hanya alamat tersebut yang boleh mengakses API.</li>
                    </ul>

                    <h2 class="fw-semibold fs-13 mb-2">Ketentuan Akses API · Versi {{ $termsVersion }}</h2>
                    <ul class="fs-12 tx-mute mb-0 ps-3">
                        <li>Data usaha dan kontak harus benar serta dapat digunakan admin untuk menghubungi kamu.</li>
                        <li>Domain/website wajib diisi untuk integrasi API.</li>
                        <li>IP server bersifat opsional. Jika diisi, hanya alamat tersebut yang boleh mengakses API.</li>
                        <li>Jaga API key secara rahasia. Membuat ulang key langsung mencabut key sebelumnya.</li>
                        <li>Pesanan API memakai harga sesuai level akun dan dibayar dari saldo.</li>
                        <li>Atlantic Pedia dapat menolak atau menangguhkan akses bila ditemukan penyalahgunaan atau pelanggaran.</li>
                        <li>Penangguhan menghentikan pesanan API baru, tetapi tidak menghapus riwayat transaksi.</li>
                    </ul>
                    <a href="{{ route('pages.terms') }}" class="fs-11">Baca syarat dan ketentuan umum</a>
                </div>

                <form method="POST" action="{{ route('settings.reseller.activate') }}" class="d-flex flex-column gap-3">
                    @csrf
                    <div class="row g-3">
                        <div class="col-12">
                            <x-ui.input
                                name="website"
                                type="url"
                                label="Domain / website *"
                                :value="old('website', $user->reseller_website)"
                                placeholder="https://contoh.com"
                                hint="Website atau aplikasi yang akan memakai API."
                                required
                            />
                        </div>
                        <div class="col-md-6">
                            <x-ui.select
                                name="contact_channel"
                                label="Kanal kontak *"
                                placeholder="Pilih kanal kontak"
                                :options="['telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'other' => 'Lainnya']"
                                :value="old('contact_channel', $user->reseller_contact_channel)"
                                required
                            />
                        </div>
                        <div class="col-md-6">
                            <x-ui.input
                                name="contact"
                                label="Username, nomor, atau tautan kontak *"
                                :value="old('contact', $user->reseller_contact)"
                                placeholder="@username atau tautan"
                                required
                                maxlength="255"
                            />
                        </div>
                        <div class="col-12">
                            <x-ui.input
                                name="allowed_ips"
                                label="IP server untuk API (opsional)"
                                :value="old('allowed_ips', implode(', ', $user->reseller_allowed_ips ?? []))"
                                placeholder="203.0.113.10, 2001:db8::10"
                                hint="Pisahkan beberapa IP dengan koma atau spasi. Maksimal 20 alamat; pastikan IP server stabil."
                            />
                        </div>
                    </div>

                    <x-ui.check-card
                        name="accept_terms"
                        label="Saya sudah membaca dan menyetujui Ketentuan Akses API versi {{ $termsVersion }}."
                        required
                        :checked="old('accept_terms')"
                    />
                    @error('accept_terms')<div class="err show">{{ $message }}</div>@enderror
                    @error('reseller')<div class="err show">{{ $message }}</div>@enderror

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn-navy">Kirim Permohonan Akses API</button>
                        <a href="{{ route('settings.reseller.docs') }}" class="btn-soft">Lihat Dokumentasi API</a>
                    </div>
                </form>
            </x-ui.card>
        @endif
    @else
        <div class="card-ap r-card p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <span class="ibox ibox-48 bg-mint-l tx-mintt"><span class="ms">storefront</span></span>
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-semibold fs-13">Akses API Aktif</span>
                        <span class="pill bg-mint-l tx-mintt">Aktif</span>
                    </div>
                    <div class="tx-mute fs-11">Akses API aktif sejak {{ $user->reseller_since?->locale('id')->translatedFormat('d F Y') }} · Level {{ $tier->label() }}, diskon {{ $discountLabel }} dari harga jual</div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if (in_array($user->reseller_status, [null, 'active'], true))
                    <a href="{{ route('settings.reseller.dashboard') }}" class="btn-navy">
                        <span class="ms ms-sm align-middle">space_dashboard</span> Dashboard Penjualan
                    </a>
                @endif
                <a href="{{ route('settings.reseller.docs') }}" class="btn-soft">Dokumentasi API</a>
            </div>
        </div>

        <x-ui.card id="reseller-start" title="Langkah berikutnya">
            <p class="fs-12 tx-mute mb-3">Status hanya ditampilkan untuk hal yang dapat dipastikan sistem; halaman ini tidak melacak apakah dokumentasi sudah dibaca atau key sudah disalin.</p>
            <div class="row g-3">
                    <div class="col-12">
                        <x-ui.card title="Mulai dengan API" pad="p-3 h-100">
                            <ol class="fs-12 mb-3 ps-3">
                                <li class="mb-2">
                                    @if ($user->reseller_api_key_hint)
                                        <span class="pill bg-mint-l tx-mintt">Siap</span>
                                        API key sudah dibuat. Salin dan simpan dengan aman dari bagian
                                        <a href="#api-key">API Key</a>.
                                    @else
                                        <span class="pill bg-gold tx-gold">Perlu dibuat</span>
                                        Buat API key sebelum menghubungkan aplikasi.
                                        <a href="#api-key">Buat API key</a>.
                                    @endif
                                </li>
                                <li class="mb-2">Ambil daftar produk dan harga sesuai level akun melalui <a href="{{ route('settings.reseller.docs') }}#doc-produk">dokumentasi produk API</a>.</li>
                                <li class="mb-2">Pastikan saldo cukup sebelum mengirim pesanan API. <a href="{{ route('deposits.create') }}">Isi saldo</a>.</li>
                                <li>Buat pesanan dan pantau statusnya melalui <a href="{{ route('settings.reseller.docs') }}#doc-pesanan">panduan pesanan API</a>.</li>
                            </ol>
                            <a href="{{ route('settings.reseller.docs') }}" class="btn-soft">Buka Dokumentasi API</a>
                        </x-ui.card>
                    </div>
            </div>
        </x-ui.card>

        <x-ui.card id="api-key" title="API Key">
            <x-slot:header>
                <span class="pill bg-sky-l tx-navy">Kredensial API</span>
            </x-slot:header>

            @if (session('api_key'))
                <div role="status" aria-live="polite">
                    <p class="fs-12 tx-mute mb-2">
                        Ini API key kamu. <span class="fw-semibold">Salin dan simpan di tempat aman sekarang</span> —
                        key asli tidak akan ditampilkan lagi setelah halaman ini ditutup.
                    </p>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <pre class="ap-log-pre flex-grow-1 mb-0">{{ session('api_key') }}</pre>
                        <button type="button" class="btn-soft" data-copy="{{ session('api_key') }}" data-copy-label="API Key">
                            <span class="ms ms-sm">content_copy</span> Salin
                        </button>
                    </div>
                </div>
            @else
                <p class="fs-12 tx-mute mb-2">
                    @if ($user->reseller_api_key_hint)
                        API key aktif: <span class="fw-semibold num">{{ $user->reseller_api_key_hint }}</span>
                        (hanya awalan yang ditampilkan). Server menyimpan hash key, bukan key aslinya.
                    @else
                        API key belum dibuat. Buat key untuk mulai memakai integrasi API.
                    @endif
                </p>
            @endif

            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('settings.reseller.regenerate') }}"
                      data-confirm="Buat ulang API key akan menonaktifkan key lama. Pastikan kamu sudah menyimpan key baru. Lanjutkan?">
                    @csrf
                    <button type="submit" class="btn-soft">
                        <span class="ms ms-sm">{{ $user->reseller_api_key_hint ? 'refresh' : 'key' }}</span>
                        {{ $user->reseller_api_key_hint ? 'Buat Ulang API Key' : 'Buat API Key' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('settings.reseller.deactivate') }}"
                      data-confirm="Nonaktifkan akses API? API key akan dicabut dan akses API langsung berhenti."
                      data-confirm-title="Nonaktifkan Akses API" data-confirm-ok="Nonaktifkan" data-confirm-danger>
                    @csrf
                    <button type="submit" class="btn-soft tx-err">
                        <span class="ms ms-sm">person_off</span> Nonaktifkan
                    </button>
                </form>
            </div>
        </x-ui.card>

        <x-ui.card id="webhook" title="Webhook Status Pesanan">
            <p class="fs-12 tx-mute mb-3">
                Notifikasi otomatis untuk perubahan status pesanan API. Gunakan URL HTTPS publik;
                setiap request ditandatangani dengan secret yang hanya ditampilkan saat dibuat.
            </p>

            @if (session('webhook_secret'))
                <div class="card-ap r-card p-3 mb-3 bg-gold" role="status">
                    <p class="fs-12 fw-semibold mb-2">Salin secret webhook sekarang. Secret ini tidak akan ditampilkan lagi.</p>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <pre class="ap-log-pre flex-grow-1 mb-0">{{ session('webhook_secret') }}</pre>
                        <button type="button" class="btn-soft" data-copy="{{ session('webhook_secret') }}" data-copy-label="Webhook Secret">
                            <span class="ms ms-sm">content_copy</span> Salin
                        </button>
                    </div>
                </div>
            @endif

            <p class="fs-12 mb-3">
                Secret aktif:
                <span class="fw-semibold num">{{ $user->reseller_webhook_secret_hint ?? 'Belum dibuat' }}</span>
                · Status pengiriman:
                <span class="fw-semibold">{{ $user->reseller_webhook_last_status ?? 'Belum ada pengiriman' }}</span>
                @if ($user->reseller_webhook_last_sent_at)
                    · {{ $user->reseller_webhook_last_sent_at->locale('id')->translatedFormat('d F Y H:i') }}
                @endif
            </p>

            <form method="POST" action="{{ route('settings.reseller.webhook.update') }}" class="d-flex flex-column gap-2 mb-3">
                @csrf
                @method('PUT')
                <x-ui.input
                    name="webhook_url"
                    type="url"
                    label="URL webhook"
                    placeholder="https://contoh.com/webhook/atlantic"
                    :value="old('webhook_url', $user->reseller_webhook_url)"
                    hint="Kosongkan URL lalu simpan untuk menonaktifkan webhook."
                />
                <div>
                    <button type="submit" class="btn-navy">Simpan URL Webhook</button>
                </div>
            </form>

            <form method="POST" action="{{ route('settings.reseller.webhook.secret') }}"
                  data-confirm="Membuat secret baru akan langsung membatalkan secret lama. Perbarui konfigurasi endpoint kamu. Lanjutkan?"
                  data-confirm-title="Buat Secret Webhook Baru" data-confirm-danger>
                @csrf
                <button type="submit" class="btn-soft">
                    <span class="ms ms-sm">key</span>
                    {{ $user->reseller_webhook_secret_hint ? 'Buat Ulang Secret' : 'Buat Secret Webhook' }}
                </button>
            </form>
        </x-ui.card>

        <x-ui.card title="Cara Pakai Singkat">
            <ol class="fs-12 mb-3 ps-3">
                <li>Ambil daftar produk &amp; harga sesuai level akun lewat <code>GET {{ url('/api/v1/reseller/products') }}</code>.</li>
                <li>Pastikan saldo kamu cukup untuk membayar pesanan (harga sesuai level akun).</li>
                <li>Buat pesanan lewat <code>POST {{ url('/api/v1/reseller/orders') }}</code> dengan tujuan (target) produk.</li>
                <li>Pantau status pesanan lewat <code>GET {{ url('/api/v1/reseller/orders') }}</code>.</li>
            </ol>
            <a href="{{ route('settings.reseller.docs') }}" class="btn-navy">Buka Dokumentasi API Lengkap</a>
        </x-ui.card>
    @endif
</div>
@endsection
