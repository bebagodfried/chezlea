<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

readonly class ListUsersUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(array $filters = []): LengthAwarePaginator
    {
        if (isset($filters['active'])) {
            $filters['active'] = filter_var($filters['active'], FILTER_VALIDATE_BOOLEAN);
        }

        return $this->userRepository->getUsers($filters);
    }
}
