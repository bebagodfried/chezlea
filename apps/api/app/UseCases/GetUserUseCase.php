<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

readonly class GetUserUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $userId): User
    {
        $user = $this->userRepository->findById($userId);

        if (! $user) {
            throw new GravelException(
                message: __('http-statuses.404'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        return $user;
    }
}
