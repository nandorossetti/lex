<?php

namespace Database\Factories;

use App\Enums\EmailMessageStatus;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailMessage>
 */
class EmailMessageFactory extends Factory
{
    protected $model = EmailMessage::class;

    public function definition(): array
    {
        return [
            'email_account_id' => EmailAccount::factory(),
            'message_id_header' => '<'.$this->faker->uuid().'@example.com>',
            'imap_uid' => $this->faker->unique()->numberBetween(1, 999999),
            'subject' => $this->faker->sentence(8),
            'from_email' => $this->faker->safeEmail(),
            'from_name' => $this->faker->name(),
            'to_addresses' => [['name' => 'Despacho', 'email' => 'despacho@example.com']],
            'sent_at' => now()->subHours($this->faker->numberBetween(1, 72)),
            'received_at' => now()->subHours($this->faker->numberBetween(0, 71)),
            'body_preview' => $this->faker->paragraph(),
            'has_attachments' => $this->faker->boolean(40),
            'attachments_count' => 0,
            'status' => EmailMessageStatus::Pendiente->value,
        ];
    }
}
