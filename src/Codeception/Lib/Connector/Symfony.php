<?php

declare(strict_types=1);

namespace Codeception\Lib\Connector;

use Closure;
use InvalidArgumentException;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelBrowser;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\Profiler\Profiler;

use function array_filter;
use function array_key_exists;
use function function_exists;
use function in_array;
use function is_array;
use function property_exists;

/**
 * @property KernelInterface $kernel
 */
class Symfony extends HttpKernelBrowser
{
    private ContainerInterface $container;
    private bool $hasPerformedRequest = false;

    public function __construct(
        HttpKernelInterface $kernel,
        /** @var array<non-empty-string, object> */
        public array $persistentServices = [],
        private bool $reboot = true,
        /** Called after every kernel reboot. */
        public ?Closure $onReboot = null,
    ) {
        parent::__construct($kernel);
        $this->followRedirects();
        $this->container = $this->resolveContainer();
        $this->rebootKernel();
    }

    protected function doRequest(object $request): Response
    {
        if ($this->reboot) {
            $this->hasPerformedRequest ? $this->rebootKernel() : $this->hasPerformedRequest = true;
        }

        return parent::doRequest($request);
    }

    /**
     * Reboots the kernel.
     *
     * Services from the list of persistent services
     * are updated from service container before kernel shutdown
     * and injected into newly initialized container after kernel boot.
     */
    public function rebootKernel(): void
    {
        $this->updatePersistentServices();

        if ($this->kernel instanceof Kernel) {
            $this->ensureKernelShutdown();
            $this->kernel->boot();
        }

        $this->container = $this->resolveContainer();

        $this->injectPersistentServices();

        $this->getProfiler()?->enable();

        if ($this->onReboot !== null) {
            ($this->onReboot)();
        }
    }

    /**
     * Shuts the kernel down without resetting the persistent services.
     *
     * The persistent services are detached from the old container first, so neither
     * the container reset (`kernel.reset` tags, e.g. DBAL connections on Symfony 8.2+)
     * nor bundle shutdown hooks (e.g. DoctrineBundle closing connections) reach them.
     *
     * Before Symfony 8.2, DoctrineBundle::shutdown() closes every connection listed in
     * the `doctrine.connections` parameter. Hiding it during shutdown also keeps open
     * the connections that are not persisted themselves but are held by persisted
     * services (e.g. an EntityManager).
     */
    protected function ensureKernelShutdown(): void
    {
        $this->kernel->boot();

        $container = $this->kernel->getContainer();
        if (!$container instanceof Container) {
            $this->kernel->shutdown();
            return;
        }

        foreach (['services', 'privates'] as $property) {
            $reflection = new ReflectionProperty(Container::class, $property);
            $registered = $reflection->getValue($container);
            if (is_array($registered)) {
                $reflection->setValue($container, array_filter(
                    $registered,
                    fn(mixed $service): bool => !in_array($service, $this->persistentServices, true)
                ));
            }
        }

        // declared by the compiled container class, not by Container itself
        $parameters = property_exists($container, 'parameters') ? new ReflectionProperty($container, 'parameters') : null;
        $registered = $parameters?->getValue($container);
        if ($parameters === null || !is_array($registered) || !array_key_exists('doctrine.connections', $registered)) {
            $this->kernel->shutdown();
            return;
        }

        $connections = $registered['doctrine.connections'];
        unset($registered['doctrine.connections']);
        $parameters->setValue($container, $registered);
        try {
            $this->kernel->shutdown();
        } finally {
            $restored = $parameters->getValue($container);
            if (is_array($restored)) {
                $restored['doctrine.connections'] = $connections;
                $parameters->setValue($container, $restored);
            }
        }
    }

    private function resolveContainer(): ContainerInterface
    {
        $container = $this->kernel->getContainer();

        /** @var ContainerInterface $testContainer */
        $testContainer = $container->has('test.service_container') ? $container->get('test.service_container') : $container;

        return $testContainer;
    }

    private function getProfiler(): ?Profiler
    {
        foreach (['.container.private.profiler', 'profiler'] as $id) {
            if ($this->container->has($id)) {
                $profiler = $this->container->get($id);

                return $profiler instanceof Profiler ? $profiler : null;
            }
        }

        return null;
    }

    private function updatePersistentServices(): void
    {
        foreach ($this->persistentServices as $name => $_) {
            if ($this->container->has($name)) {
                $this->persistentServices[$name] = $this->container->get($name);
            }
        }
    }

    private function injectPersistentServices(): void
    {
        foreach ($this->persistentServices as $name => $service) {
            try {
                $this->container->set($name, $service);
            } catch (InvalidArgumentException $e) {
                if (function_exists('codecept_debug')) {
                    codecept_debug("[Symfony] Can't set persistent service {$name}: {$e->getMessage()}");
                }
            }
        }
    }
}
