@if(!empty($isSuperuser) && !empty($platformBranding))
    <form
        method="POST"
        action="{{ route('settings.branding.update') }}"
        enctype="multipart/form-data"
        class="space-y-6"
    >
        @csrf
        @if(!empty($selectedSchoolId))
            <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
        @endif

        <!-- Identitas Teks: Versi & Copyright -->
        <div class="p-5 sm:p-6 rounded-xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
            <div class="border-b border-slate-100 pb-3 flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Identitas Versi &amp; Copyright Platform</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Ditampilkan pada halaman login serta footer aplikasi untuk seluruh pengguna.</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200/70 text-[11px] font-semibold">
                    Global Platform
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="space-y-1.5">
                    <label for="app_version" class="font-semibold text-slate-700 block">
                        Versi Aplikasi <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="app_version"
                        type="text"
                        name="app_version"
                        value="{{ old('app_version', $platformBranding['version']) }}"
                        required
                        maxlength="50"
                        placeholder="Contoh: Versi 2.0 (LMS Edition)"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] font-mono"
                    />
                    <p class="text-[11px] text-slate-400">Membantu identifikasi rilis saat pelaporan teknis.</p>
                </div>

                <div class="space-y-1.5">
                    <label for="app_copyright" class="font-semibold text-slate-700 block">
                        Teks Copyright <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="app_copyright"
                        type="text"
                        name="app_copyright"
                        value="{{ old('app_copyright', $platformBranding['copyright']) }}"
                        required
                        maxlength="150"
                        placeholder="Contoh: © 2026 Bitanic — PT Makerindo"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                    />
                    <p class="text-[11px] text-slate-400">Hak cipta resmi yang tampil di halaman login &amp; footer.</p>
                </div>
            </div>
        </div>

        <!-- Pengaturan Logo Platform -->
        <div class="p-5 sm:p-6 rounded-xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Logo Platform</h3>
                <p class="text-xs text-slate-500 mt-0.5">Format yang didukung: PNG, JPG, WEBP, atau SVG (maksimal 2 MB per file).</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
                <!-- Logo Terang (Untuk Background Gelap / Hero Login) -->
                <div
                    x-data="{
                        previewUrl: null,
                        resetChecked: false,
                        fileError: '',
                        defaultUrl: '{{ asset('logo.png') }}',
                        currentUrl: '{{ $platformBranding['logo_light_url'] }}',
                        handleFileChange(event) {
                            this.fileError = '';
                            if (this.previewUrl) {
                                URL.revokeObjectURL(this.previewUrl);
                                this.previewUrl = null;
                            }
                            const f = event.target.files[0];
                            if (!f) return;
                            if (f.size > 2 * 1024 * 1024) {
                                const mb = (f.size / (1024 * 1024)).toFixed(1);
                                this.fileError = `Ukuran logo (${mb} MB) melebihi batas maksimal 2 MB.`;
                                event.target.value = '';
                                return;
                            }
                            this.resetChecked = false;
                            this.previewUrl = URL.createObjectURL(f);
                        },
                        handleResetToggle() {
                            if (this.resetChecked) {
                                if (this.previewUrl) {
                                    URL.revokeObjectURL(this.previewUrl);
                                    this.previewUrl = null;
                                }
                                this.$refs.fileInput.value = '';
                                this.fileError = '';
                            }
                        }
                    }"
                    class="p-4 rounded-xl border border-slate-200/80 bg-slate-50/50 space-y-3"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-800">Logo Latar Gelap (Hero Login)</span>
                        <template x-if="previewUrl">
                            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-semibold">Preview Baru (Belum Disimpan)</span>
                        </template>
                        <template x-if="!previewUrl && resetChecked">
                            <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-semibold">Akan Direset ke Default</span>
                        </template>
                        <template x-if="!previewUrl && !resetChecked">
                            @if(!empty($platformBranding['logo_light_path']))
                                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-semibold">Kustom Aktif</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-slate-200/70 text-slate-600 text-[10px] font-medium">Bawaan Sistem</span>
                            @endif
                        </template>
                    </div>

                    <div class="h-24 rounded-xl bg-[#0c3c26] flex items-center justify-center p-4 border border-emerald-900/40">
                        <img
                            :src="resetChecked ? defaultUrl : (previewUrl || currentUrl)"
                            src="{{ $platformBranding['logo_light_url'] }}"
                            alt="Preview Logo Terang"
                            class="h-14 w-full max-w-[220px] object-contain object-center"
                        />
                    </div>

                    <div class="space-y-2">
                        <input
                            x-ref="fileInput"
                            type="file"
                            name="logo_light"
                            accept=".png,.jpg,.jpeg,.webp,.svg"
                            @change="handleFileChange($event)"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-800 hover:file:bg-emerald-100 cursor-pointer"
                        />
                        <p x-show="fileError" x-text="fileError" x-cloak class="text-[11px] font-medium text-rose-600"></p>
                        @if(!empty($platformBranding['logo_light_path']))
                            <label class="inline-flex items-center gap-2 text-[11px] text-rose-600 font-medium cursor-pointer">
                                <input type="checkbox" name="reset_logo_light" value="1" x-model="resetChecked" @change="handleResetToggle()" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                <span>Kembalikan ke logo bawaan (default)</span>
                            </label>
                        @endif
                    </div>
                </div>

                <!-- Logo Gelap (Untuk Background Terang / Card Login & Sidebar) -->
                <div
                    x-data="{
                        previewUrl: null,
                        resetChecked: false,
                        fileError: '',
                        defaultUrl: '{{ asset('logo-dark.png') }}',
                        currentUrl: '{{ $platformBranding['logo_dark_url'] }}',
                        handleFileChange(event) {
                            this.fileError = '';
                            if (this.previewUrl) {
                                URL.revokeObjectURL(this.previewUrl);
                                this.previewUrl = null;
                            }
                            const f = event.target.files[0];
                            if (!f) return;
                            if (f.size > 2 * 1024 * 1024) {
                                const mb = (f.size / (1024 * 1024)).toFixed(1);
                                this.fileError = `Ukuran logo (${mb} MB) melebihi batas maksimal 2 MB.`;
                                event.target.value = '';
                                return;
                            }
                            this.resetChecked = false;
                            this.previewUrl = URL.createObjectURL(f);
                        },
                        handleResetToggle() {
                            if (this.resetChecked) {
                                if (this.previewUrl) {
                                    URL.revokeObjectURL(this.previewUrl);
                                    this.previewUrl = null;
                                }
                                this.$refs.fileInput.value = '';
                                this.fileError = '';
                            }
                        }
                    }"
                    class="p-4 rounded-xl border border-slate-200/80 bg-slate-50/50 space-y-3"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-800">Logo Latar Terang (Card Login &amp; Sidebar)</span>
                        <template x-if="previewUrl">
                            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-semibold">Preview Baru (Belum Disimpan)</span>
                        </template>
                        <template x-if="!previewUrl && resetChecked">
                            <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-semibold">Akan Direset ke Default</span>
                        </template>
                        <template x-if="!previewUrl && !resetChecked">
                            @if(!empty($platformBranding['logo_dark_path']))
                                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-semibold">Kustom Aktif</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-slate-200/70 text-slate-600 text-[10px] font-medium">Bawaan Sistem</span>
                            @endif
                        </template>
                    </div>

                    <div class="h-24 rounded-xl bg-white flex items-center justify-center p-4 border border-slate-200">
                        <img
                            :src="resetChecked ? defaultUrl : (previewUrl || currentUrl)"
                            src="{{ $platformBranding['logo_dark_url'] }}"
                            alt="Preview Logo Gelap"
                            class="h-14 w-full max-w-[220px] object-contain object-center"
                        />
                    </div>

                    <div class="space-y-2">
                        <input
                            x-ref="fileInput"
                            type="file"
                            name="logo_dark"
                            accept=".png,.jpg,.jpeg,.webp,.svg"
                            @change="handleFileChange($event)"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-800 hover:file:bg-emerald-100 cursor-pointer"
                        />
                        <p x-show="fileError" x-text="fileError" x-cloak class="text-[11px] font-medium text-rose-600"></p>
                        @if(!empty($platformBranding['logo_dark_path']))
                            <label class="inline-flex items-center gap-2 text-[11px] text-rose-600 font-medium cursor-pointer">
                                <input type="checkbox" name="reset_logo_dark" value="1" x-model="resetChecked" @change="handleResetToggle()" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                <span>Kembalikan ke logo bawaan (default)</span>
                            </label>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end">
            <button
                type="submit"
                class="px-5 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors flex items-center gap-2 cursor-pointer"
            >
                <i data-lucide="save" class="w-4 h-4"></i>
                <span>Simpan Pengaturan Branding</span>
            </button>
        </div>
    </form>
@endif
