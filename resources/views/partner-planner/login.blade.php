<x-partner-planner-layout :profile="$profile">
    <div class="flex min-h-screen items-center justify-center px-4 py-10">
        <div class="w-full max-w-md space-y-5">
            <div class="pp-card p-6 sm:p-8 text-center">
                <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl border"
                     style="background-color: var(--pp-accent-soft); border-color: var(--pp-border);">
                    <img src="/planner-icon-192.png" alt="Planner" class="h-12 w-12 rounded-xl">
                </div>

                <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-800">
                    {{ $profile?->planner_title ?? 'My Sweet Daily Planner' }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    พื้นที่วางแผนส่วนตัวของ <span class="font-semibold" style="color: var(--pp-accent-text);">{{ $profile?->partner_name ?? 'ที่รัก' }}</span> 🌸
                </p>

                @if (! $tablesReady)
                    <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-left text-xs text-amber-800 space-y-1.5">
                        <div class="font-bold">ยังไม่ได้สร้างตารางฐานข้อมูล Planner</div>
                        <p>ให้โฟล์คเข้าสู่ระบบ Admin แล้วกด <strong>Run Migrations</strong> ที่ <code class="underline">/admin/system</code> ก่อนนะ</p>
                    </div>
                @elseif (! $hasPin && $isOwnerSignedIn)
                    <div class="mt-6 text-left space-y-4">
                        <div class="rounded-2xl p-3.5 text-xs" style="background-color: var(--pp-accent-soft); color: var(--pp-accent-text);">
                            ✨ มึงล็อกอินเป็นเจ้าของระบบอยู่ — ตั้งรหัส PIN เริ่มต้นให้แฟนตรงนี้ได้เลย!
                        </div>

                        <form method="POST" action="{{ route('partner-planner.auth.setup-pin') }}" class="space-y-3">
                            @csrf
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">ชื่อเล่นแฟน (แสดงบนหัวแอป)</label>
                                <input type="text" name="partner_name" value="{{ old('partner_name', $profile->partner_name) }}"
                                       class="pp-input" placeholder="เช่น ที่รัก, มายด์, เบบี๋">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">ตั้งรหัส PIN (4–16 ตัวอักษร/ตัวเลข)</label>
                                <input type="password" name="pin" required minlength="4" maxlength="16"
                                       inputmode="numeric" class="pp-input text-center tracking-widest text-lg font-bold"
                                       placeholder="••••">
                            </div>
                            <button type="submit" class="pp-btn-primary w-full py-2.5">
                                บันทึก PIN และเข้าสู่ Planner ✨
                            </button>
                        </form>
                    </div>
                @elseif (! $hasPin && ! $hasGoogle)
                    <div class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800 space-y-2">
                        <div class="font-bold">ยังไม่ได้ตั้งค่าการเข้าใช้งาน</div>
                        <p>กรุณาให้โฟล์คตั้ง PIN หรือสร้างลิงก์เข้าใช้งานที่หน้า <strong>/portfolio/partner-planner</strong> ก่อนนะ 💕</p>
                        <a href="{{ route('portfolio.partner-planner.index') }}" class="pp-btn-soft inline-flex mt-2">
                            ไปหน้าตั้งค่าของโฟล์ค →
                        </a>
                    </div>
                @else
                    @if ($hasPin)
                        <form method="POST" action="{{ route('partner-planner.auth.pin') }}"
                              x-data="{
                                  pin: '',
                                  tap(d) { if (this.pin.length < 12) this.pin += d; },
                                  back() { this.pin = this.pin.slice(0, -1); }
                              }"
                              class="mt-6 space-y-4">
                            @csrf

                            <div>
                                <label for="pin-input" class="block text-xs font-semibold text-slate-500 mb-2">
                                    ใส่รหัส PIN ของเราเพื่อเปิดสมุดแพลนเนอร์ 🔒
                                </label>
                                <input id="pin-input" type="password" name="pin" x-model="pin"
                                       required minlength="4" maxlength="16" inputmode="numeric" autocomplete="current-password"
                                       class="pp-input text-center text-2xl font-extrabold tracking-[0.45em] py-2.5"
                                       placeholder="••••">
                            </div>

                            {{-- Touch Keypad for Mobile --}}
                            <div class="grid grid-cols-3 gap-2 max-w-[240px] mx-auto">
                                @foreach ([1,2,3,4,5,6,7,8,9] as $digit)
                                    <button type="button" @click="tap('{{ $digit }}')"
                                            class="h-12 rounded-2xl border font-bold text-lg text-slate-700 bg-white hover:bg-slate-50 active:scale-95 transition cursor-pointer"
                                            style="border-color: var(--pp-border);">
                                        {{ $digit }}
                                    </button>
                                @endforeach
                                <button type="button" @click="pin = ''"
                                        class="h-12 rounded-2xl border text-xs font-semibold text-slate-500 bg-white hover:bg-slate-50 active:scale-95 transition cursor-pointer"
                                        style="border-color: var(--pp-border);">
                                    ล้าง
                                </button>
                                <button type="button" @click="tap('0')"
                                        class="h-12 rounded-2xl border font-bold text-lg text-slate-700 bg-white hover:bg-slate-50 active:scale-95 transition cursor-pointer"
                                        style="border-color: var(--pp-border);">
                                    0
                                </button>
                                <button type="button" @click="back()"
                                        class="h-12 rounded-2xl border text-sm font-semibold text-slate-600 bg-white hover:bg-slate-50 active:scale-95 transition cursor-pointer"
                                        style="border-color: var(--pp-border);">
                                    ⌫
                                </button>
                            </div>

                            <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                                <input type="checkbox" name="remember" value="1" checked class="rounded border-slate-300">
                                <span>จำเครื่องนี้ไว้ 90 วัน (เปิดจากหน้าจอโฮมได้เลย)</span>
                            </label>

                            <button type="submit" :disabled="pin.length < 4" class="pp-btn-primary w-full py-3">
                                ปลดล็อกแพลนเนอร์ 🌸
                            </button>
                        </form>
                    @endif

                    @if ($hasGoogle)
                        <div class="mt-4 pt-4 border-t" style="border-color: var(--pp-border);">
                            <a href="{{ route('partner-planner.auth.google') }}"
                               class="pp-btn-ghost w-full py-2.5 justify-center">
                                <svg class="h-4 w-4" viewBox="0 0 48 48" aria-hidden="true">
                                    <path fill="#FFC107" d="M43.611 20.083H42V20H24v8h11.303c-1.649 4.657-6.08 8-11.303 8c-6.627 0-12-5.373-12-12s5.373-12 12-12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.046 6.053 29.268 4 24 4C12.955 4 4 12.955 4 24s8.955 20 20 20s20-8.955 20-20c0-1.341-.138-2.65-.389-3.917z"/>
                                    <path fill="#FF3D00" d="M6.306 14.691l6.571 4.819C14.655 15.108 18.961 12 24 12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.046 6.053 29.268 4 24 4C16.318 4 9.656 8.337 6.306 14.691z"/>
                                    <path fill="#4CAF50" d="M24 44c5.166 0 9.86-1.977 13.409-5.192l-6.19-5.238A11.91 11.91 0 0 1 24 36c-5.202 0-9.619-3.317-11.283-7.946l-6.522 5.025C9.505 39.556 16.227 44 24 44z"/>
                                    <path fill="#1976D2" d="M43.611 20.083H42V20H24v8h11.303a12.04 12.04 0 0 1-4.087 5.571l.003-.002l6.19 5.238C36.971 39.205 44 34 44 24c0-1.341-.138-2.65-.389-3.917z"/>
                                </svg>
                                <span>เข้าสู่ระบบด้วย Google</span>
                            </a>
                        </div>
                    @endif
                @endif
            </div>

            <div class="text-center text-xs text-slate-400">
                <span>แยกเป็นส่วนตัวจากระบบการเงินของโฟล์ค 100% 🔒</span>
                @if ($isOwnerSignedIn)
                    · <a href="{{ route('portfolio.partner-planner.index') }}" class="underline hover:text-slate-600">จัดการตั้งค่า (โฟล์ค)</a>
                @endif
            </div>
        </div>
    </div>
</x-partner-planner-layout>
