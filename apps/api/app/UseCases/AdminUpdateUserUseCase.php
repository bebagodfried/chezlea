<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Facades\DB;

readonly class AdminUpdateUserUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly ToggleUserActivationUseCase $activation,
    ) {}

    public function execute(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->userRepository->update($user, [
                'username'  => $data['username'] ?? $user->username,
                'firstname' => $data['firstname'],
                'lastname'  => $data['lastname'],
                'email'     => $data['email'],
            ]);
            if (array_key_exists('roles', $data)) {
                $user->syncRoles($data['roles']);
            }
            if (array_key_exists('active', $data)) {
                $user = $this->activation->execute($user, (bool) $data['active']);
            }

            return $user->fresh();
        });
    }
}
