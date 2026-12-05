<x-portfolio-layout>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-8">

    {{-- Flash Notifications --}}
    @if (session('status'))
        <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-emerald-300 text-sm flex items-center justify-between shadow-lg">
            <div class="flex items-center gap-3">
                <span class="text-xl">✅</span>
                <span>{{ session('status') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-400 hover:text-white text-xs font-mono">✕ ปิด</button>
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-4 text-rose-300 text-sm flex items-center justify-between shadow-lg">
            <div class="flex items-center gap-3">
                <span class="text-xl">⚠️</span>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-rose-400 hover:text-white text-xs font-mono">✕ ปิด</button>
        </div>
    @endif

    @php
        $totalChannels = $channels->count();
        $activeChannels = $channels->where('is_active', true)->count();
        $totalNotified = $channels->sum('notified_count');
    @endphp

    {{-- 1. Top Header Banner --}}
    <div class="relative rounded-3xl border border-rose-500/30 bg-gradient-to-br from-[#1b0d14] via-[#141720] to-[#0f172a] p-6 sm:p-8 shadow-2xl overflow-hidden">
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
            <div class="flex items-start sm:items-center gap-4">
                <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-rose-500/20 text-rose-400 border border-rose-500/30 text-3xl shadow-inner">
                    📺
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                            YouTube → Discord Notifier
                        </h1>
                        <span class="rounded-lg bg-rose-500/20 px-2.5 py-0.5 text-xs font-bold text-rose-300 border border-rose-500/30 font-mono">
                            RSS · FREE QUOTA
                        </span>
                    </div>
                    <p class="mt-1 text-xs sm:text-sm text-slate-300">
                        แจ้งเตือนคลิปใหม่เฉพาะช่อง YouTube ที่เลือก ยิงเข้า Discord อัตโนมัติทุก 10 นาที (ฟรี 100% ไม่ใช้ YouTube API Key)
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="rounded-2xl bg-slate-900/90 border border-slate-800 px-4 py-2.5 text-center">
                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-mono">ช่องที่เลือก</div>
                    <div class="text-lg font-black text-white">{{ $totalChannels }}</div>
                </div>
                <div class="rounded-2xl bg-slate-900/90 border border-slate-800 px-4 py-2.5 text-center">
                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-mono">เปิดแจ้งเตือน</div>
                    <div class="text-lg font-black text-emerald-400">{{ $activeChannels }}</div>
                </div>
                <div class="rounded-2xl bg-slate-900/90 border border-slate-800 px-4 py-2.5 text-center">
                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-mono">ส่งแล้ว</div>
                    <div class="text-lg font-black text-sky-400">{{ $totalNotified }}</div>
                </div>

                <form method="POST" action="{{ route('portfolio.youtube.check-now') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-2 rounded-2xl bg-rose-600 hover:bg-rose-700 px-4 py-3 text-xs sm:text-sm font-bold text-white shadow-lg transition cursor-pointer">
                        <span>🔄</span>
                        <span>เช็คคลิปใหม่ตอนนี้</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- 2. Discord Webhook & Add Channel Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Discord Webhook Settings --}}
        <div class="rounded-2xl border border-slate-800 bg-slate-950 p-5 sm:p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800 pb-3">
                <div>
                    <h2 class="text-sm sm:text-base font-bold text-white">🔔 Discord Webhook ปลายทาง</h2>
                    <p class="text-xs text-slate-400 mt-0.5">ใช้ Discord Webhook ที่มีอยู่แล้วในระบบให้อัตโนมัติ (หรือวาง URL ใหม่ถ้าอยากแยกห้องเฉพาะ YouTube)</p>
                </div>
                @if (($youtubeDiscordSource ?? null) === 'youtube')
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold text-emerald-300 shrink-0">● ใช้ Webhook เฉพาะ YouTube</span>
                @elseif (($youtubeDiscordSource ?? null) === 'health')
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold text-emerald-300 shrink-0">● พร้อมใช้งาน (ใช้ Discord ส่วนตัวที่มีอยู่แล้ว)</span>
                @elseif (($youtubeDiscordSource ?? null) === 'global')
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold text-emerald-300 shrink-0">● พร้อมใช้งาน (ใช้ Discord หลักที่มีอยู่แล้ว)</span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-500/20 px-2.5 py-1 text-[11px] font-bold text-amber-300 shrink-0">○ ยังไม่ได้ตั้งค่า</span>
                @endif
            </div>

            <form method="POST" action="{{ route('portfolio.youtube.discord.update') }}" class="space-y-3">
                @csrf
                <div>
                    <label for="youtube_discord_webhook" class="block text-xs font-semibold text-slate-300 mb-1.5">
                        Webhook URL เฉพาะห้อง YouTube (ไม่บังคับ)
                    </label>
                    <input type="url" name="youtube_discord_webhook" id="youtube_discord_webhook"
                           value="{{ old('youtube_discord_webhook', $youtubeDiscordWebhook ?? '') }}"
                           placeholder="เว้นว่าง = ใช้ Discord Webhook ที่มีอยู่แล้วอัตโนมัติ"
                           class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs sm:text-sm text-slate-200 font-mono focus:outline-none focus:border-indigo-500">
                    @if (isset($errors) && $errors->has('youtube_discord_webhook'))
                        <p class="mt-1 text-xs text-rose-400">{{ $errors->first('youtube_discord_webhook') }}</p>
                    @endif
                    <p class="mt-1 text-[11px] text-slate-400">
                        @if (!empty($youtubeDiscordActive))
                            ตอนนี้พร้อมส่งเข้า Discord แล้ว กด "ทดสอบส่งเข้า Discord" ด้านล่างเพื่อเช็คห้องได้เลย หรือวาง URL ใหม่เพื่อแยกห้องเฉพาะ YouTube
                        @else
                            สร้างใน Discord: Edit Channel → Integrations → Webhooks → New Webhook → Copy Webhook URL
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                        <span>💾</span>
                        <span>บันทึก Webhook</span>
                    </button>
                </div>
            </form>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-800 pt-3">
                <form method="POST" action="{{ route('portfolio.youtube.discord.test') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 px-4 py-2 text-xs font-bold text-sky-300 transition cursor-pointer">
                        <span>🧪</span>
                        <span>ทดสอบส่งเข้า Discord</span>
                    </button>
                </form>
                <span class="text-[11px] text-slate-400 font-mono">Cron: php scheduler.php (ทุก 10 นาที)</span>
            </div>
        </div>

        {{-- Add Selected Channel --}}
        <div class="rounded-2xl border border-slate-800 bg-slate-950 p-5 sm:p-6 space-y-4" x-data="{ advanced: false }">
            <div class="border-b border-slate-800 pb-3">
                <h2 class="text-sm sm:text-base font-bold text-white">➕ เพิ่มช่อง YouTube ที่อยากติดตาม</h2>
                <p class="text-xs text-slate-400 mt-0.5">วางลิงก์ช่อง (<span class="font-mono text-slate-300">@handle</span>, <span class="font-mono text-slate-300">/channel/UC...</span>) หรือ Channel ID ทีเดียวหลายช่องได้ (คั่นด้วยเว้นวรรคหรือขึ้นบรรทัดใหม่)</p>
            </div>

            <form method="POST" action="{{ route('portfolio.youtube.channels.store') }}" class="space-y-3">
                @csrf
                <div>
                    <label for="channel_input" class="block text-xs font-semibold text-slate-300 mb-1.5">
                        ลิงก์ช่อง YouTube / @handle / Channel ID (ใส่หลายช่องพร้อมกันได้)
                    </label>
                    <input type="text" name="channel_input" id="channel_input"
                           value="{{ old('channel_input') }}"
                           required
                           placeholder="เช่น https://www.youtube.com/@Lung-A https://www.youtube.com/@คุณหนูเอKhunnooA"
                           class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs sm:text-sm text-slate-200 focus:outline-none focus:border-rose-500">
                    @if (isset($errors) && $errors->has('channel_input'))
                        <p class="mt-1 text-xs text-rose-400">{{ $errors->first('channel_input') }}</p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-300 cursor-pointer select-none">
                        <input type="checkbox" name="ignore_shorts" value="1"
                               {{ old('ignore_shorts') ? 'checked' : '' }}
                               class="rounded border-slate-700 bg-slate-900 text-rose-600 focus:ring-rose-500">
                        <span>⚡ ไม่แจ้งเตือน Shorts (ข้ามคลิปสั้น)</span>
                    </label>

                    <button type="button" @click="advanced = !advanced"
                            class="text-xs text-sky-400 hover:text-sky-300 font-medium cursor-pointer">
                        <span x-text="advanced ? '▲ ซ่อนตัวเลือกเสริม' : '▼ ตัวเลือกเสริม (@mention / Webhook แยก)'"></span>
                    </button>
                </div>

                <div x-show="advanced" x-cloak class="space-y-3 rounded-xl border border-slate-800 bg-slate-900/70 p-3.5">
                    <div>
                        <label for="custom_message" class="block text-xs font-semibold text-slate-300 mb-1">
                            ข้อความนำหน้า / @mention (ไม่บังคับ)
                        </label>
                        <input type="text" name="custom_message" id="custom_message"
                               value="{{ old('custom_message') }}"
                               placeholder="เช่น <@123456789012345678> คลิปใหม่มาแล้ว!"
                               class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-sky-500">
                    </div>
                    <div>
                        <label for="discord_webhook_url" class="block text-xs font-semibold text-slate-300 mb-1">
                            Webhook เฉพาะช่องนี้ (ถ้าเว้นว่างจะใช้ Webhook หลักด้านซ้าย)
                        </label>
                        <input type="url" name="discord_webhook_url" id="discord_webhook_url"
                               value="{{ old('discord_webhook_url') }}"
                               placeholder="https://discord.com/api/webhooks/..."
                               class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-200 font-mono focus:outline-none focus:border-sky-500">
                        @if (isset($errors) && $errors->has('discord_webhook_url'))
                            <p class="mt-1 text-xs text-rose-400">{{ $errors->first('discord_webhook_url') }}</p>
                        @endif
                    </div>
                </div>

                <div class="flex items-center justify-between gap-3 pt-1">
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                        <span>➕</span>
                        <span>เพิ่มช่องเข้า Watchlist</span>
                    </button>
                    <span class="text-[11px] text-slate-400">บันทึกคลิปเก่าเงียบๆ ไม่ยิงสแปมตอนเพิ่มช่อง</span>
                </div>
            </form>
        </div>
    </div>

    {{-- 3. Tracked Channels List --}}
    <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800 pb-3">
            <div>
                <h2 class="text-base font-bold text-white">📡 ช่องที่กำลังติดตาม ({{ $totalChannels }})</h2>
                <p class="text-xs text-slate-400 mt-0.5">เลือกเปิด/พักรายช่อง กรอง Shorts หรือทดสอบยิงคลิปล่าสุดเข้า Discord ได้ทันที</p>
            </div>
        </div>

        @if ($channels->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-800 bg-slate-950/60 p-8 text-center space-y-2">
                <div class="text-3xl">📭</div>
                <div class="text-sm font-semibold text-slate-200">ยังไม่มีช่อง YouTube ในรายการ</div>
                <p class="text-xs text-slate-400">วางลิงก์ช่อง YouTube ที่ช่องด้านบน แล้วกด "เพิ่มช่องเข้า Watchlist" ได้เลย</p>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($channels as $ch)
                    <div class="rounded-2xl border {{ $ch->is_active ? 'border-slate-800 bg-slate-950' : 'border-slate-800/60 bg-slate-950/50 opacity-80' }} p-4 space-y-3"
                         x-data="{ editing: false }">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                @if ($ch->avatar_url)
                                    <img src="{{ $ch->avatar_url }}" alt="{{ $ch->name }}" referrerpolicy="no-referrer"
                                         class="h-11 w-11 shrink-0 rounded-full object-cover border border-slate-700">
                                @else
                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-500/20 text-rose-300 font-bold text-sm border border-rose-500/30">
                                        {{ mb_strtoupper(mb_substr($ch->name, 0, 2)) }}
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <a href="{{ $ch->channel_url }}" target="_blank" rel="noopener noreferrer"
                                           class="text-sm font-bold text-white hover:text-rose-400 truncate">
                                            {{ $ch->name }}
                                        </a>
                                        @if ($ch->ignore_shorts)
                                            <span class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-amber-300 border border-amber-500/30">ไม่เอา Shorts</span>
                                        @endif
                                        @if ($ch->discord_webhook_url)
                                            <span class="rounded bg-indigo-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-300 border border-indigo-500/30">Webhook แยก</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-400 font-mono truncate">
                                        {{ $ch->handle ? $ch->handle . ' · ' : '' }}{{ $ch->channel_id }}
                                    </div>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('portfolio.youtube.channels.toggle', $ch) }}">
                                @csrf
                                <button type="submit"
                                        class="rounded-full px-2.5 py-1 text-[11px] font-bold transition cursor-pointer {{ $ch->is_active ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 hover:bg-emerald-500/30' : 'bg-slate-800 text-slate-400 border border-slate-700 hover:text-white' }}">
                                    {{ $ch->is_active ? '● เปิดอยู่' : '○ พักไว้' }}
                                </button>
                            </form>
                        </div>

                        <div class="rounded-xl bg-slate-900/70 border border-slate-800/80 px-3 py-2 text-xs space-y-1">
                            @if ($ch->latestVideo)
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400 shrink-0">คลิปล่าสุด:</span>
                                    <a href="{{ $ch->latestVideo->url }}" target="_blank" rel="noopener noreferrer"
                                       class="text-slate-200 hover:text-sky-400 truncate font-medium">
                                        {{ $ch->latestVideo->title }}
                                    </a>
                                </div>
                            @else
                                <div class="text-slate-400">ยังไม่มีรายการคลิปในฐานข้อมูล</div>
                            @endif

                            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400 font-mono">
                                <span>เช็คล่าสุด: {{ $ch->last_checked_at ? $ch->last_checked_at->timezone('Asia/Bangkok')->format('d/m H:i') : 'ยังไม่เคยเช็ค' }}</span>
                                <span>ส่งแล้ว {{ $ch->notified_count }} คลิป</span>
                            </div>
                        </div>

                        @if ($ch->fail_count > 0 || $ch->last_error)
                            <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-[11px] text-rose-300">
                                ⚠️ {{ $ch->last_error ?: 'ดึงฟีดไม่สำเร็จ' }} (พลาด {{ $ch->fail_count }} ครั้ง)
                            </div>
                        @endif

                        {{-- Action buttons --}}
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('portfolio.youtube.check-now') }}">
                                    @csrf
                                    <input type="hidden" name="channel_id" value="{{ $ch->id }}">
                                    <button type="submit"
                                            class="rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 px-2.5 py-1.5 text-[11px] font-semibold text-slate-200 transition cursor-pointer">
                                        🔄 เช็คช่องนี้
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('portfolio.youtube.channels.test', $ch) }}">
                                    @csrf
                                    <button type="submit"
                                            class="rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 px-2.5 py-1.5 text-[11px] font-semibold text-sky-300 transition cursor-pointer">
                                        🧪 ทดสอบส่งคลิปล่าสุด
                                    </button>
                                </form>

                                <button type="button" @click="editing = !editing"
                                        class="rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 px-2.5 py-1.5 text-[11px] font-semibold text-slate-300 transition cursor-pointer">
                                    ⚙️ ตั้งค่า
                                </button>
                            </div>

                            <form method="POST" action="{{ route('portfolio.youtube.channels.destroy', $ch) }}"
                                  onsubmit="return confirm('ลบช่อง {{ addslashes($ch->name) }} ออกจากรายการติดตาม?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="rounded-lg bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/30 px-2.5 py-1.5 text-[11px] font-semibold text-rose-300 transition cursor-pointer">
                                    🗑️ ลบ
                                </button>
                            </form>
                        </div>

                        {{-- Inline Edit Form --}}
                        <form x-show="editing" x-cloak method="POST" action="{{ route('portfolio.youtube.channels.update', $ch) }}"
                              class="space-y-2.5 rounded-xl border border-slate-800 bg-slate-900 p-3 pt-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">ชื่อช่อง</label>
                                <input type="text" name="name" value="{{ $ch->name }}" required
                                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">ข้อความนำหน้า / @mention</label>
                                <input type="text" name="custom_message" value="{{ $ch->custom_message }}"
                                       placeholder="เช่น <@123456789012345678>"
                                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Webhook แยกเฉพาะช่อง (เว้นว่าง = ใช้หลัก)</label>
                                <input type="url" name="discord_webhook_url" value="{{ $ch->discord_webhook_url }}"
                                       placeholder="https://discord.com/api/webhooks/..."
                                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 font-mono">
                            </div>
                            <div class="flex flex-wrap items-center gap-4 pt-1">
                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                                    <input type="checkbox" name="is_active" value="1" {{ $ch->is_active ? 'checked' : '' }}
                                           class="rounded border-slate-700 bg-slate-950 text-emerald-500">
                                    <span>เปิดแจ้งเตือน</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                                    <input type="checkbox" name="ignore_shorts" value="1" {{ $ch->ignore_shorts ? 'checked' : '' }}
                                           class="rounded border-slate-700 bg-slate-950 text-rose-500">
                                    <span>ไม่แจ้งเตือน Shorts</span>
                                </label>
                            </div>
                            <div class="flex items-center justify-end gap-2 pt-1">
                                <button type="button" @click="editing = false"
                                        class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700 cursor-pointer">
                                    ยกเลิก
                                </button>
                                <button type="submit"
                                        class="rounded-lg bg-sky-600 hover:bg-sky-700 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">
                                    บันทึกการแก้ไข
                                </button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- 4. Recent Discord Notifications --}}
    <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 sm:p-6 space-y-4">
        <div class="border-b border-slate-800 pb-3">
            <h2 class="text-base font-bold text-white">📜 ประวัติที่ส่งเข้า Discord ล่าสุด</h2>
            <p class="text-xs text-slate-400 mt-0.5">แสดงสูงสุด 15 คลิปล่าสุดที่ยิงแจ้งเตือนสำเร็จ</p>
        </div>

        @if ($recentVideos->isEmpty())
            <p class="text-xs text-slate-400">ยังไม่มีประวัติการแจ้งเตือน — เมื่อมีคลิปใหม่หรือกดทดสอบส่ง ระบบจะบันทึกไว้ที่นี่</p>
        @else
            <div class="divide-y divide-slate-800">
                @foreach ($recentVideos as $video)
                    <div class="py-3 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3 min-w-0">
                            @if ($video->thumbnail_url)
                                <img src="{{ $video->thumbnail_url }}" alt="" referrerpolicy="no-referrer"
                                     class="h-12 w-20 shrink-0 rounded-lg object-cover border border-slate-800">
                            @endif
                            <div class="min-w-0">
                                <a href="{{ $video->url }}" target="_blank" rel="noopener noreferrer"
                                   class="text-xs sm:text-sm font-semibold text-slate-100 hover:text-rose-400 truncate block">
                                    {{ $video->is_short ? '⚡ [Shorts] ' : '' }}{{ $video->title }}
                                </a>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    <span>{{ $video->channel?->name ?? 'YouTube' }}</span>
                                    @if ($video->notified_at)
                                        · <span class="font-mono">ส่งเมื่อ {{ $video->notified_at->timezone('Asia/Bangkok')->format('d/m/Y H:i น.') }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <a href="{{ $video->url }}" target="_blank" rel="noopener noreferrer"
                           class="shrink-0 rounded-lg bg-slate-800 hover:bg-slate-700 px-2.5 py-1.5 text-[11px] font-semibold text-slate-300">
                            เปิดคลิป ↗
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

</div>

</x-portfolio-layout>
