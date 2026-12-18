<?php

namespace App\Livewire\Admin\Reports\Concerns;

use App\Support\ReportPeriod;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Attributes\Url;

trait WithReportPeriodFilter
{
    #[Url(as: 'preset')]
    public string $preset = ReportPeriod::PRESET_LAST_7_DAYS;

    #[Url(as: 'from')]
    public ?string $fromDate = null;

    #[Url(as: 'to')]
    public ?string $toDate = null;

    public ?string $periodError = null;

    public function mountWithReportPeriodFilter(): void
    {
        $now = Carbon::now(ReportPeriod::TIMEZONE);

        if ($this->preset === ReportPeriod::PRESET_CUSTOM) {
            $this->fromDate ??= $now->copy()->subDays(6)->toDateString();
            $this->toDate ??= $now->toDateString();
        }
    }

    public function updatedPreset(string $value): void
    {
        $this->periodError = null;

        if ($value === ReportPeriod::PRESET_CUSTOM) {
            $now = Carbon::now(ReportPeriod::TIMEZONE);
            $this->fromDate = $this->fromDate ?: $now->copy()->subDays(6)->toDateString();
            $this->toDate = $this->toDate ?: $now->toDateString();
        }

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function updatedFromDate(): void
    {
        $this->periodError = null;

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function updatedToDate(): void
    {
        $this->periodError = null;

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function applyCustomRange(): void
    {
        $this->preset = ReportPeriod::PRESET_CUSTOM;
        $this->periodError = null;

        try {
            ReportPeriod::custom($this->fromDate, $this->toDate);
        } catch (InvalidArgumentException $e) {
            $this->periodError = $e->getMessage();
            $this->dispatch('naati-toast',
                type: 'error',
                title: 'Invalid Date Range',
                message: $this->periodError,
            );
        }

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    /**
     * @return array<string, string>
     */
    public function presetOptions(): array
    {
        $now = Carbon::now(ReportPeriod::TIMEZONE);

        return [
            ReportPeriod::PRESET_TODAY => 'Today ('.$now->format('d M').')',
            ReportPeriod::PRESET_YESTERDAY => 'Yesterday ('.$now->copy()->subDay()->format('d M').')',
            ReportPeriod::PRESET_LAST_7_DAYS => 'Last 7 Days',
            ReportPeriod::PRESET_LAST_30_DAYS => 'Last 30 Days',
            ReportPeriod::PRESET_THIS_MONTH => 'This Month ('.$now->format('M Y').')',
            ReportPeriod::PRESET_PREVIOUS_MONTH => 'Previous Month ('.$now->copy()->startOfMonth()->subMonthNoOverflow()->format('M Y').')',
            ReportPeriod::PRESET_CURRENT_FY => 'Current FY ('.ReportPeriod::financialYearKey($now).')',
            ReportPeriod::PRESET_PREVIOUS_FY => 'Previous FY ('.ReportPeriod::financialYearKey($now->copy()->subYear()).')',
            ReportPeriod::PRESET_CUSTOM => 'Custom Date Range',
        ];
    }

    protected function resolveReportPeriod(): ReportPeriod
    {
        $now = Carbon::now(ReportPeriod::TIMEZONE);

        try {
            $period = ReportPeriod::fromPreset($this->preset, $this->fromDate, $this->toDate, $now);
            $this->periodError = null;

            return $period;
        } catch (InvalidArgumentException $e) {
            $this->periodError = $e->getMessage();

            return ReportPeriod::fromPreset(ReportPeriod::PRESET_LAST_7_DAYS, now: $now);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function reportQueryParams(): array
    {
        $params = ['preset' => $this->preset];

        if ($this->preset === ReportPeriod::PRESET_CUSTOM) {
            if (is_string($this->fromDate) && $this->fromDate !== '') {
                $params['from'] = $this->fromDate;
            }
            if (is_string($this->toDate) && $this->toDate !== '') {
                $params['to'] = $this->toDate;
            }
        }

        return $params;
    }
}
