<?php

namespace App\Services;

use App\Models\DeliveryInstructionOption;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryInstructionService
{
    public const CUSTOM_TEXT_MAX_LENGTH = 500;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     label: string,
     *     code: string,
     *     display_order?: int,
     *     is_active?: bool,
     *     allows_custom_text?: bool
     * }  $data
     */
    public function createOption(User $actor, array $data): DeliveryInstructionOption
    {
        return DB::transaction(function () use ($data): DeliveryInstructionOption {
            $code = strtolower(trim((string) $data['code']));
            if ($code === '' || DeliveryInstructionOption::query()->where('code', $code)->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'A unique delivery instruction code is required.',
                ]);
            }

            $option = DeliveryInstructionOption::query()->create([
                'label' => trim((string) $data['label']),
                'code' => $code,
                'display_order' => (int) ($data['display_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'allows_custom_text' => (bool) ($data['allows_custom_text'] ?? false),
            ]);

            $this->auditLogger->log(
                action: 'delivery_instruction_option.created',
                subject: $option,
                targetLabel: $option->code,
                newState: [
                    'label' => $option->label,
                    'code' => $option->code,
                ],
            );

            return $option;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateOption(User $actor, DeliveryInstructionOption $option, array $data): DeliveryInstructionOption
    {
        return DB::transaction(function () use ($option, $data): DeliveryInstructionOption {
            $locked = DeliveryInstructionOption::query()->whereKey($option->id)->lockForUpdate()->firstOrFail();

            $code = array_key_exists('code', $data)
                ? strtolower(trim((string) $data['code']))
                : $locked->code;

            if ($code === '') {
                throw ValidationException::withMessages([
                    'code' => 'A unique delivery instruction code is required.',
                ]);
            }

            $duplicate = DeliveryInstructionOption::query()
                ->where('code', $code)
                ->whereKeyNot($locked->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'A unique delivery instruction code is required.',
                ]);
            }

            $locked->fill([
                'label' => array_key_exists('label', $data) ? trim((string) $data['label']) : $locked->label,
                'code' => $code,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $locked->display_order,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                'allows_custom_text' => array_key_exists('allows_custom_text', $data)
                    ? (bool) $data['allows_custom_text']
                    : $locked->allows_custom_text,
            ])->save();

            $this->auditLogger->log(
                action: 'delivery_instruction_option.updated',
                subject: $locked,
                targetLabel: $locked->code,
                newState: [
                    'label' => $locked->label,
                    'code' => $locked->code,
                    'is_active' => $locked->is_active,
                    'display_order' => $locked->display_order,
                ],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    public function moveOrder(User $actor, int $optionId, string $direction): void
    {
        DB::transaction(function () use ($optionId, $direction): void {
            $ordered = DeliveryInstructionOption::query()
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $index = $ordered->search(static fn (DeliveryInstructionOption $row): bool => $row->id === $optionId);
            if ($index === false) {
                return;
            }

            $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
            if (! isset($ordered[$swapIndex])) {
                return;
            }

            $items = $ordered->all();
            $temp = $items[$index];
            $items[$index] = $items[$swapIndex];
            $items[$swapIndex] = $temp;

            foreach ($items as $seq => $item) {
                $item->update(['display_order' => $seq + 1]);
            }
        });

        $this->auditLogger->log(
            action: 'delivery_instruction_option.reordered',
            subject: DeliveryInstructionOption::query()->find($optionId),
            targetLabel: (string) $optionId,
            newState: ['direction' => $direction],
        );
    }

    /**
     * @return Collection<int, DeliveryInstructionOption>
     */
    public function activeOptions(): Collection
    {
        return DeliveryInstructionOption::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Build immutable snapshot + courier-facing text. Rejects overlong custom text.
     *
     * @param  list<int>  $optionIds
     * @return array{snapshot: array{options: list<array{id: int, label: string, code: string}>, custom_text: ?string}, courier_text: ?string}
     */
    public function buildSnapshot(array $optionIds, ?string $customText = null): array
    {
        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        $customText = $customText !== null ? trim($customText) : null;
        if ($customText === '') {
            $customText = null;
        }

        if ($customText !== null && mb_strlen($customText) > self::CUSTOM_TEXT_MAX_LENGTH) {
            throw ValidationException::withMessages([
                'custom_text' => 'Custom delivery instructions may not exceed '.self::CUSTOM_TEXT_MAX_LENGTH.' characters.',
            ]);
        }

        $options = collect();
        if ($optionIds !== []) {
            $options = DeliveryInstructionOption::query()
                ->whereIn('id', $optionIds)
                ->where('is_active', true)
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();

            if ($options->count() !== count($optionIds)) {
                throw ValidationException::withMessages([
                    'delivery_instruction_option_ids' => 'One or more delivery instruction options are invalid or inactive.',
                ]);
            }
        }

        $snapshotOptions = $options->map(fn (DeliveryInstructionOption $option): array => [
            'id' => $option->id,
            'label' => $option->label,
            'code' => $option->code,
        ])->values()->all();

        $parts = $options->pluck('label')->all();
        if ($customText !== null) {
            $parts[] = $customText;
        }

        $courierText = $parts === [] ? null : implode(' | ', $parts);

        return [
            'snapshot' => [
                'options' => $snapshotOptions,
                'custom_text' => $customText,
            ],
            'courier_text' => $courierText,
        ];
    }
}
