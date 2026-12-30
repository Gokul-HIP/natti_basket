@props([
    'id' => 'time-12h-'.uniqid(),
    'model' => '',
    'optional' => false,
    'value' => '',
])
@php
    $minutes = [];
    for ($m = 0; $m < 60; $m += 5) {
        $minutes[] = sprintf('%02d', $m);
    }
    $chevronBg = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E\")";
@endphp
<div
    id="{{ $id }}"
    class="time-12h-row"
    style="display:inline-flex;flex-wrap:nowrap;align-items:center;gap:6px;max-width:100%;"
    x-data="{
        val: @entangle($model),
        hour: '',
        minute: '',
        meridiem: 'AM',
        syncFromVal(v) {
            const raw = String(v || '').trim().slice(0, 5);
            const m = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(raw);
            if (!m) {
                this.hour = '';
                this.minute = '';
                this.meridiem = 'AM';
                return;
            }
            const h24 = Number(m[1]);
            this.meridiem = h24 >= 12 ? 'PM' : 'AM';
            const h12 = h24 % 12;
            this.hour = String(h12 === 0 ? 12 : h12);
            this.minute = m[2];
        },
        syncToVal() {
            if (!this.hour || this.minute === '') {
                this.val = '';
                return;
            }
            let h24 = Number(this.hour) % 12;
            if (this.meridiem === 'PM') h24 += 12;
            this.val = String(h24).padStart(2, '0') + ':' + String(this.minute).padStart(2, '0');
        },
        clear() {
            this.hour = '';
            this.minute = '';
            this.meridiem = 'AM';
            this.val = '';
        },
        init() {
            this.syncFromVal(this.val);
            this.$watch('val', (next) => this.syncFromVal(next));
        }
    }"
    data-testid="time-12h-{{ $model }}"
>
    <select
        x-model="hour"
        @change="if (hour && minute === '') minute = '00'; syncToVal();"
        aria-label="Hour"
        style="width:64px;flex:0 0 64px;min-height:38px;appearance:none;-webkit-appearance:none;background-image:{{ $chevronBg }};background-repeat:no-repeat;background-position:right 6px center;padding:6px 22px 6px 10px;"
        class="rounded-control border border-input-border bg-input-bg text-body-sm text-input-text focus:border-input-focus focus:outline-none"
    >
        <option value="">HH</option>
        @for ($h = 1; $h <= 12; $h++)
            <option value="{{ $h }}">{{ $h }}</option>
        @endfor
    </select>
    <span class="text-outline" style="flex:0 0 auto;font-weight:600;">:</span>
    <input
        type="text"
        inputmode="numeric"
        maxlength="2"
        list="{{ $id }}-mins"
        x-model="minute"
        @change="if (minute !== '') { minute = String(Math.max(0, Math.min(59, Number(minute) || 0))).padStart(2, '0'); } syncToVal();"
        placeholder="MM"
        aria-label="Minute"
        style="width:64px;flex:0 0 64px;min-height:38px;text-align:center;padding:6px 8px;"
        class="rounded-control border border-input-border bg-input-bg text-body-sm text-input-text focus:border-input-focus focus:outline-none"
    />
    <datalist id="{{ $id }}-mins">
        @foreach ($minutes as $min)
            <option value="{{ $min }}"></option>
        @endforeach
    </datalist>
    <select
        x-model="meridiem"
        @change="syncToVal()"
        aria-label="AM or PM"
        style="width:72px;flex:0 0 72px;min-height:38px;appearance:none;-webkit-appearance:none;background-image:{{ $chevronBg }};background-repeat:no-repeat;background-position:right 6px center;padding:6px 22px 6px 10px;"
        class="rounded-control border border-input-border bg-input-bg text-body-sm text-input-text focus:border-input-focus focus:outline-none"
    >
        <option value="AM">AM</option>
        <option value="PM">PM</option>
    </select>
    @if ($optional)
        <button
            type="button"
            x-show="hour !== '' || minute !== ''"
            @click="clear()"
            style="flex:0 0 auto;white-space:nowrap;padding:4px 8px;"
            class="rounded-control border border-border-subtle text-xs font-medium text-outline hover:text-primary"
            aria-label="Clear time"
        >Clear</button>
    @endif
</div>
