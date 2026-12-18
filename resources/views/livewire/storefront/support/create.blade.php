<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="support-create">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('storefront.profile') }}">Account</a> •
                        <a href="{{ route('storefront.support.index') }}">My Support</a> •
                        <span aria-current="page">Contact Us</span>
                    </nav>
                    <h1 class="display-title">Contact Us</h1>
                    <p class="lede">Tell us what you need help with. We reply by email and in this conversation.</p>
                </div>
            </div>

            <form
                wire:submit="save"
                class="nb-support-form-card"
                data-testid="support-create-form"
                x-data
                x-on:submit="
                    const first = $el.querySelector('[aria-invalid=true], .field-error');
                    if (first) first.closest('.nb-support-field')?.querySelector('input,select,textarea')?.focus();
                "
            >
                <div class="nb-support-form-grid nb-support-form-grid--2">
                    <div class="nb-support-field">
                        <span>Category</span>
                        <select wire:model="category" required data-testid="support-category" aria-invalid="{{ $errors->has('category') ? 'true' : 'false' }}">
                            <option value="">Select category</option>
                            @foreach ($categoryOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('category') <span class="field-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="nb-support-field">
                        <span>Related order (optional)</span>
                        <select wire:model="orderId" data-testid="support-order" aria-invalid="{{ $errors->has('orderId') || $errors->has('order_id') ? 'true' : 'false' }}">
                            <option value="">No linked order</option>
                            @foreach ($orders as $order)
                                <option value="{{ $order->id }}">
                                    {{ $order->order_code }} • {{ $order->created_at?->format('d M') }}
                                    @if ($order->payable_amount_paise !== null)
                                        • ₹{{ number_format(((int) $order->payable_amount_paise) / 100, 0) }}
                                    @endif
                                </option>
                            @endforeach
                        </select>
                        @error('order_id') <span class="field-error">{{ $message }}</span> @enderror
                        @error('orderId') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="nb-support-field" style="margin-top:1rem">
                    <span>Priority</span>
                    <div class="nb-support-priority" role="radiogroup" aria-label="Priority" data-testid="support-priority">
                        @foreach ($priorityOptions as $value => $label)
                            <label>
                                <input type="radio" wire:model="priority" value="{{ $value }}" />
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('priority') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="nb-support-field" style="margin-top:1rem">
                    <span>Subject</span>
                    <input type="text" wire:model.live="subject" maxlength="180" required data-testid="support-subject" aria-invalid="{{ $errors->has('subject') ? 'true' : 'false' }}" />
                    <div class="nb-support-field__hint">
                        <span>Keep it short and clear</span>
                        <span>{{ mb_strlen($subject) }}/180</span>
                    </div>
                    @error('subject') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="nb-support-field" style="margin-top:1rem">
                    <span>Describe the issue</span>
                    <textarea
                        wire:model.live="body"
                        rows="6"
                        maxlength="5000"
                        required
                        data-testid="support-body"
                        placeholder="Share what happened, order details if relevant, and how we can help."
                        aria-invalid="{{ $errors->has('body') ? 'true' : 'false' }}"
                    ></textarea>
                    <div class="nb-support-field__hint">
                        <span>Include useful details for faster help</span>
                        <span>{{ mb_strlen($body) }}/5000</span>
                    </div>
                    @error('body') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div style="margin-top:1rem">
                    <x-support.uploader skin="storefront" wire-property="attachments" :max-files="$maxFiles" :max-kb="$maxKb" />
                    @error('attachments') <span class="field-error">{{ $message }}</span> @enderror
                    @error('attachments.*') <span class="field-error">{{ $message }}</span> @enderror
                </div>

                <div class="nb-support-form-actions">
                    <a href="{{ route('storefront.support.index') }}" class="btn btn-secondary">Cancel</a>
                    <button
                        type="submit"
                        class="btn btn-primary"
                        wire:loading.attr="disabled"
                        wire:target="save,attachments"
                        data-support-submit
                        data-testid="support-submit"
                    >
                        <span wire:loading.remove wire:target="save">Submit ticket</span>
                        <span wire:loading wire:target="save">Submitting…</span>
                    </button>
                </div>
            </form>
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
