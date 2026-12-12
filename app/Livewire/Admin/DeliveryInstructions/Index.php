<?php

namespace App\Livewire\Admin\DeliveryInstructions;

use App\Models\DeliveryInstructionOption;
use App\Services\DeliveryInstructionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public ?int $editingOptionId = null;

    public string $label = '';

    public string $code = '';

    public bool $isActive = true;

    public bool $allowsCustomText = false;

    public function mount(): void
    {
        Gate::authorize('delivery-instructions.manage');
    }

    public function startCreate(): void
    {
        Gate::authorize('delivery-instructions.manage');
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'delivery-instruction-form-modal');
    }

    public function startEdit(int $optionId): void
    {
        Gate::authorize('delivery-instructions.manage');

        $option = DeliveryInstructionOption::query()->findOrFail($optionId);

        $this->resetValidation();
        $this->editingOptionId = $option->id;
        $this->label = $option->label;
        $this->code = $option->code;
        $this->isActive = (bool) $option->is_active;
        $this->allowsCustomText = (bool) $option->allows_custom_text;
        $this->dispatch('open-modal', name: 'delivery-instruction-form-modal');
    }

    public function saveOption(DeliveryInstructionService $service): void
    {
        Gate::authorize('delivery-instructions.manage');

        $this->validate([
            'label' => ['required', 'string', 'max:180'],
            'code' => ['required', 'string', 'max:64'],
        ]);

        try {
            if ($this->editingOptionId !== null) {
                $option = DeliveryInstructionOption::query()->findOrFail($this->editingOptionId);
                $service->updateOption(auth()->user(), $option, [
                    'label' => $this->label,
                    'code' => $this->code,
                    'is_active' => $this->isActive,
                    'allows_custom_text' => $this->allowsCustomText,
                ]);
                $toast = 'Option updated';
            } else {
                $service->createOption(auth()->user(), [
                    'label' => $this->label,
                    'code' => $this->code,
                    'is_active' => $this->isActive,
                    'allows_custom_text' => $this->allowsCustomText,
                ]);
                $toast = 'Option saved';
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'delivery-instruction-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: $toast, message: 'Delivery instruction option saved.');
    }

    public function toggleActive(int $optionId, DeliveryInstructionService $service): void
    {
        Gate::authorize('delivery-instructions.manage');

        $option = DeliveryInstructionOption::query()->findOrFail($optionId);
        $service->updateOption(auth()->user(), $option, [
            'is_active' => ! $option->is_active,
        ]);

        $this->dispatch('naati-toast', type: 'success', title: 'Option status updated', message: 'Active flag changed.');
    }

    public function moveOrder(int $optionId, string $direction, DeliveryInstructionService $service): void
    {
        Gate::authorize('delivery-instructions.manage');
        $service->moveOrder(auth()->user(), $optionId, $direction);
        $this->dispatch('naati-toast', type: 'success', title: 'Order updated', message: 'Display sequence changed.');
    }

    public function render(): View
    {
        $options = DeliveryInstructionOption::query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate(20);

        return view('livewire.admin.delivery-instructions.index', [
            'options' => $options,
        ])->layout('layouts.admin', [
            'title' => 'Delivery Instructions',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Delivery Instructions'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(['editingOptionId', 'label', 'code']);
        $this->isActive = true;
        $this->allowsCustomText = false;
    }
}
