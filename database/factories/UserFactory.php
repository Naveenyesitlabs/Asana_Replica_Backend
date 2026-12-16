<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        $email = fake()->unique()->safeEmail();
        $now = now('UTC');

        return [
            'user_id' => (string) Str::uuid(),
            'email' => $email,
            'email_normalized' => mb_strtolower($email),
            'password_hash' => static::$password ??= Hash::make('ExamplePass123!'),
            'full_name' => fake()->name(),
            'account_status' => 'ACTIVE',
            'user_role' => 'STANDARD_USER',
            'email_verified_at' => $now,
            'account_preferences' => [
                'language' => 'en',
                'timezone' => 'UTC',
                'date_format' => 'ISO',
            ],
            'notification_preferences' => [
                'in_app' => ['assignment' => true, 'mention' => true, 'invitation' => true, 'due_date' => true],
                'email' => ['assignment' => true, 'mention' => true, 'invitation' => true, 'due_date' => true],
            ],
            'registered_at' => $now,
            'password_changed_at' => $now,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_status' => 'PENDING_VERIFICATION',
            'email_verified_at' => null,
        ]);
    }
}
