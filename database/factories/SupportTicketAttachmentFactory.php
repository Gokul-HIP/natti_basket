<?php

namespace Database\Factories;

use App\Models\SupportTicketAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicketAttachment>
 */
class SupportTicketAttachmentFactory extends Factory
{
    protected $model = SupportTicketAttachment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uploaded_by' => null,
            'disk' => 'local',
            'path' => 'support-tickets/'.fake()->uuid().'.pdf',
            'original_name' => 'evidence.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 1024,
        ];
    }
}
