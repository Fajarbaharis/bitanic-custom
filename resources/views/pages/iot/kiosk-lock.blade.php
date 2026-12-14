<!DOCTYPE html>
<html lang="id" class="h-full antialiased bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kunci Kiosk {{ $device->code }} — Bitanic</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 font-sans flex items-center justify-center p-4 sm:p-6">
    <div
        class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-sm p-6 sm:p-7 space-y-6"
        x-data="{
            pinInput: '',
            appendDigit(d) {
                if (this.pinInput.length < 6) {
                    this.pinInput += String(d);
                }
            }
        }"
    >
        <div class="flex items-center gap-3.5">
            <img src="{{ asset('logo.png') }}" alt="Bitanic" class="w-11 h-11 rounded-xl object-contain bg-[#0c3c26] p-1.5 shrink-0">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2 py-0.5 rounded-md bg-[#0c3c26] text-white font-mono text-xs font-bold">{{ $device->code }}</span>
                    <span class="text-xs font-semibold text-slate-500">Mode Kiosk Terkunci</span>
                </div>
                <h1 class="text-base font-bold text-slate-900 truncate mt-0.5">{{ $device->name }}</h1>
                <p class="text-[11px] text-slate-500 truncate">{{ $device->school?->name ?? 'Laboratorium ATPH 4.0' }}</p>
            </div>
        </div>

        @if(session('success'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs font-semibold text-emerald-900">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->has('pin'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
                {{ $errors->first('pin') }}
            </div>
        @endif

        @if(! $pinConfigured)
            <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 text-xs text-amber-950 space-y-1.5">
                <div class="font-bold">PIN Kiosk Belum Diatur</div>
                <p class="leading-relaxed">
                    Admin Sekolah atau Superuser perlu menyetel <strong>PIN Kiosk (4–6 digit)</strong> terlebih dahulu melalui menu <strong>Pengaturan Sekolah (/settings)</strong> sebelum layar kiosk ini dapat dibuka.
                </p>
            </div>
        @else
            <form method="POST" action="{{ route('display.kiosk.drawers.unlock', ['device' => $device->code, 'token' => $kioskToken]) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="redirect_to" value="{{ $redirectTarget ?? 'monitor' }}">
                <input type="hidden" name="pin" :value="pinInput">

                <div class="text-center space-y-1">
                    <div class="text-sm font-bold text-slate-900">Masukkan PIN Kiosk</div>
                    <p class="text-xs text-slate-500">Sekali buka berlaku untuk sesi hari ini (hingga 23:59 WIB).</p>
                </div>

                {{-- PIN Dots --}}
                <div class="h-14 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center gap-3">
                    <template x-for="idx in 6" :key="idx">
                        <span
                            class="w-3.5 h-3.5 rounded-full transition-colors"
                            :class="pinInput.length >= idx ? 'bg-[#0c3c26]' : 'bg-slate-200'"
                        ></span>
                    </template>
                </div>

                {{-- Touch Numeric Keypad --}}
                <div class="grid grid-cols-3 gap-2.5">
                    @foreach([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
                        <button
                            type="button"
                            @click="appendDigit('{{ $digit }}')"
                            class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-lg font-bold font-tabular text-slate-900 cursor-pointer"
                        >
                            {{ $digit }}
                        </button>
                    @endforeach
                    <button
                        type="button"
                        @click="pinInput = ''"
                        class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                    >
                        Ulang
                    </button>
                    <button
                        type="button"
                        @click="appendDigit('0')"
                        class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-lg font-bold font-tabular text-slate-900 cursor-pointer"
                    >
                        0
                    </button>
                    <button
                        type="button"
                        @click="pinInput = pinInput.slice(0, -1)"
                        class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                    >
                        Hapus
                    </button>
                </div>

                <button
                    type="submit"
                    :disabled="pinInput.length < 4"
                    class="w-full py-3.5 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] disabled:opacity-40 text-white text-sm font-bold cursor-pointer min-h-[48px]"
                >
                    Buka Kiosk
                </button>
            </form>
        @endif
    </div>
</body>
</html>
