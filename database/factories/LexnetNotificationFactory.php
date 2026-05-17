<?php

namespace Database\Factories;

use App\Enums\LexnetMessageClass;
use App\Enums\LexnetNotificationStatus;
use App\Models\LexnetNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LexnetNotification>
 */
class LexnetNotificationFactory extends Factory
{
    protected $model = LexnetNotification::class;

    public function definition(): array
    {
        return [
            'external_id' => 'LEXNET-'.$this->faker->unique()->numerify('############'),
            'message_class' => LexnetMessageClass::Notificacion->value,
            'status' => LexnetNotificationStatus::Pendiente->value,
            'subject' => $this->faker->sentence(6),
            'court_name' => 'JUZGADO DE LO CIVIL Nº '.$this->faker->numberBetween(1, 30).' DE '.$this->faker->city(),
            'court_code' => (string) $this->faker->numberBetween(2807900, 2807999),
            'court_city' => $this->faker->city(),
            'procedure_number' => $this->faker->numberBetween(1, 999).'/'.now()->year,
            'procedure_type' => 'Procedimiento Ordinario',
            'nig' => '28079'.$this->faker->numerify('#####').'C'.$this->faker->numerify('#######'),
            'jurisdiction' => 'civil',
            'issued_at' => now()->subDays($this->faker->numberBetween(0, 10)),
            'received_at' => now()->subDays($this->faker->numberBetween(0, 5)),
            'metadata' => ['raw_class' => 'NOTIFICACION'],
            'source_zip_filename' => 'mensaje_LEXNET_'.$this->faker->numerify('############').'.zip',
            'source_zip_checksum' => hash('sha256', $this->faker->uuid()),
            'uploaded_by' => User::factory(),
        ];
    }

    public function acknowledged(): self
    {
        return $this->state(fn () => [
            'status' => LexnetNotificationStatus::AcuseRecibido->value,
            'acknowledged_at' => now(),
        ]);
    }

    public function linked(): self
    {
        return $this->state(fn () => [
            'status' => LexnetNotificationStatus::Vinculada->value,
            'acknowledged_at' => now(),
        ]);
    }
}
