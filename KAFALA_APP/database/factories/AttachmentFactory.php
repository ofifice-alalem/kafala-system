<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Disbursement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'attachable_type' => Disbursement::class,
            'attachable_id' => Disbursement::factory(),
            'original_name' => 'receipt-scan.pdf',
            'storage_path' => 'private/attachments/'.fake()->uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'uploaded_by' => User::factory(),
        ];
    }
}
