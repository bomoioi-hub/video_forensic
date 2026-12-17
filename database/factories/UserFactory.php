<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'password' => 'Rahasia-Uji-123', 'is_active' => true];
    }

    public function role(string $name): static
    {
        return $this->afterCreating(fn (User $u) => $u->roles()->attach(Role::where('name', $name)->value('id')));
    }
}
