<?php

declare(strict_types=1);

namespace Tests;

use Codeception\Lib\Connector\Symfony as SymfonyConnector;
use Symfony\Component\DependencyInjection\ServicesResetterInterface;
use Symfony\Contracts\Service\ShutdownInterface;
use Tests\App\Service\ResettableService;
use Tests\Support\CodeceptTestCase;

final class SymfonyConnectorTest extends CodeceptTestCase
{
    public function testRebootDoesNotResetPersistentServices(): void
    {
        /** @var ResettableService $persisted */
        $persisted = $this->grabService(ResettableService::class);
        /** @var ResettableService $unpersisted */
        $unpersisted = $this->grabService('app.unpersisted_resettable');

        $connector = new SymfonyConnector($this->kernel, [ResettableService::class => $persisted]);
        $connector->rebootKernel();

        $this->assertSame(0, $persisted->resets);
        $this->assertSame($persisted, $this->grabService(ResettableService::class));
        $this->assertNotSame($unpersisted, $this->grabService('app.unpersisted_resettable'));

        // Kernel::shutdown() resets the container only since Symfony 8.2
        if (is_a(ServicesResetterInterface::class, ShutdownInterface::class, true)) {
            $this->assertGreaterThan(0, $unpersisted->resets);
        }
    }

    public function testOnRebootIsCalledAfterEveryReboot(): void
    {
        $calls = 0;
        $connector = new SymfonyConnector($this->kernel, [], true, function () use (&$calls): void {
            ++$calls;
        });
        $this->assertSame(1, $calls);

        $connector->rebootKernel();
        $this->assertSame(2, $calls);
    }
}
