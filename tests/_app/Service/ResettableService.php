<?php

declare(strict_types=1);

namespace Tests\App\Service;

use Symfony\Contracts\Service\ResetInterface;

final class ResettableService implements ResetInterface
{
    public int $resets = 0;

    public function reset(): void
    {
        ++$this->resets;
    }
}
