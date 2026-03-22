<?php

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ListUsersUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function all(array $filters = []): Collection
    {
        return $this->userRepository->all($filters);
    }

    public function paginate(int $perPage = 12, array $filters = []): LengthAwarePaginator
    {
        return $this->userRepository->paginate($perPage, $filters);
    }
}
