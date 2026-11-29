<x-layouts::auth title="Verifikasi Email">
    <div class="flex flex-col gap-5">
        <x-auth-header
            title="Verifikasi Alamat Email"
            description="Silakan verifikasi alamat email Anda dengan mengklik tautan yang baru saja kami kirimkan ke kotak masuk Anda."
        />

        @if (session('status') == 'verification-link-sent')
            <x-auth-session-status status="Tautan verifikasi baru telah dikirim ke alamat email yang Anda daftarkan." />
        @endif

        <div class="flex flex-col gap-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <x-button variant="primary" type="submit" class="w-full">
                    Kirim Ulang Email Verifikasi
                </x-button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-button variant="outline" type="submit" class="w-full" data-test="logout-button">
                    Keluar dari Akun
                </x-button>
            </form>
        </div>
    </div>
</x-layouts::auth>
