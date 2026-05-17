<?php

namespace Database\Factories;

use App\Enums\EmailAccountEncryption;
use App\Models\EmailAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailAccount>
 */
class EmailAccountFactory extends Factory
{
    protected $model = EmailAccount::class;

    public function definition(): array
    {
        $email = $this->faker->unique()->safeEmail();

        return [
            'user_id' => User::factory(),
            'label' => 'Buzón principal',
            'email' => $email,
            'imap_host' => 'imap.example.com',
            'imap_port' => 993,
            'imap_encryption' => EmailAccountEncryption::Ssl->value,
            'imap_username' => $email,
            'imap_password_encrypted' => 'fake-secret-not-real',
            'is_active' => true,
        ];
    }
}
