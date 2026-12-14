<?php

declare(strict_types=1);

namespace Codeception\Module;

use BadMethodCallException;
use Codeception\Exception\ModuleRequireException;
use Codeception\Lib\Connector\Symfony as SymfonyConnector;
use Codeception\Lib\Framework;
use Codeception\Lib\Interfaces\DoctrineProvider;
use Codeception\Lib\Interfaces\PartedModule;
use Codeception\Module\Doctrine as DoctrineModule;
use Codeception\Module\Symfony\BrowserAssertionsTrait;
use Codeception\Module\Symfony\CacheTrait;
use Codeception\Module\Symfony\ConsoleAssertionsTrait;
use Codeception\Module\Symfony\DataCollectorName;
use Codeception\Module\Symfony\DoctrineAssertionsTrait;
use Codeception\Module\Symfony\DomCrawlerAssertionsTrait;
use Codeception\Module\Symfony\EventsAssertionsTrait;
use Codeception\Module\Symfony\FormAssertionsTrait;
use Codeception\Module\Symfony\HttpClientAssertionsTrait;
use Codeception\Module\Symfony\HttpKernelAssertionsTrait;
use Codeception\Module\Symfony\LoggerAssertionsTrait;
use Codeception\Module\Symfony\MailerAssertionsTrait;
use Codeception\Module\Symfony\MessengerAssertionsTrait;
use Codeception\Module\Symfony\MimeAssertionsTrait;
use Codeception\Module\Symfony\NotifierAssertionsTrait;
use Codeception\Module\Symfony\ParameterAssertionsTrait;
use Codeception\Module\Symfony\RouterAssertionsTrait;
use Codeception\Module\Symfony\SecurityAssertionsTrait;
use Codeception\Module\Symfony\ServicesAssertionsTrait;
use Codeception\Module\Symfony\SessionAssertionsTrait;
use Codeception\Module\Symfony\TimeAssertionsTrait;
use Codeception\Module\Symfony\TranslationAssertionsTrait;
use Codeception\Module\Symfony\TwigAssertionsTrait;
use Codeception\Module\Symfony\ValidatorAssertionsTrait;
use Codeception\TestInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use ReflectionException;
use Symfony\Bundle\SecurityBundle\DataCollector\SecurityDataCollector;
use Symfony\Component\BrowserKit\AbstractBrowser;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpKernel\DataCollector\TimeDataCollector;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\Mailer\DataCollector\MessageDataCollector;
use Symfony\Component\Notifier\DataCollector\NotificationDataCollector;
use Symfony\Component\VarDumper\Cloner\Data;

use function class_exists;
use function codecept_root_dir;
use function count;
use function extension_loaded;
use function file_exists;
use function glob;
use function implode;
use function in_array;
use function ini_get;
use function ini_set;
use function is_object;
use function is_scalar;
use function is_string;
use function is_subclass_of;
use function sprintf;

/**
 * This module uses [Symfony's DomCrawler](https://symfony.com/doc/current/components/dom_crawler.html)
 * and [HttpKernel Component](https://symfony.com/doc/current/components/http_kernel.html) to emulate requests and test response.
 *
 * * Access Symfony services through the dependency injection container: [`$I->grabService(...)`](#grabService)
 * * Use Doctrine to test against the database: `$I->seeInRepository(...)` - see [Doctrine Module](https://codeception.com/docs/modules/Doctrine)
 * * Assert that emails would have been sent: [`$I->seeEmailIsSent()`](#seeEmailIsSent)
 * * Tests are wrapped into Doctrine transaction to speed them up.
 * * Symfony Router can be cached between requests to speed up testing.
 *
 * ## Demo Project
 *
 * <https://github.com/Codeception/symfony-module-tests>
 *
 * ## Config
 *
 * ### Symfony 5.4, 6.4, 7.4 or 8.1
 *
 * * `app_path`: 'src' - Specify custom path to your app dir, where the kernel interface is located.
 * * `environment`: 'local' - Environment used for load kernel
 * * `kernel_class`: 'App\Kernel' - Kernel class name
 * * `em_service`: 'doctrine.orm.entity_manager' - Use the stated EntityManager to pair with Doctrine Module.
 * * `debug`: true - Turn on/off [debug mode](https://codeception.com/docs/Debugging)
 * * `cache_router`: 'false' - Enable router caching between tests in order to [increase performance](http://lakion.com/blog/how-did-we-speed-up-sylius-behat-suite-with-blackfire) (can have an impact on ajax requests sending via '$I->sendAjaxPostRequest()')
 * * `rebootable_client`: 'true' - Reboot client's kernel before each request
 * * `guard`: 'false' - Enable custom authentication system with guard (only for Symfony 5.4)
 * * `bootstrap`: 'false' - Enable the test environment setup with the tests/bootstrap.php file if it exists or with Symfony DotEnv otherwise. If false, it does nothing.
 * * `authenticator`: 'false' - Enable custom authentication system with authenticator (only for Symfony 6.0 or higher)
 *
 * #### Sample `Functional.suite.yml`
 *
 *     modules:
 *        enabled:
 *           - Symfony:
 *               app_path: 'src'
 *               environment: 'test'
 *
 *
 * ## Public Properties
 *
 * * kernel - HttpKernel instance
 * * client - current Crawler instance
 *
 * ## Parts
 *
 * * `services`: Includes methods related to the Symfony dependency injection container (DIC):
 *     * grabContainer
 *     * grabService
 *     * mockService
 *     * persistService
 *     * persistPermanentService
 *     * unmockService
 *     * unpersistService
 *
 * See [WebDriver module](https://codeception.com/docs/modules/WebDriver#Loading-Parts-from-other-Modules)
 * for general information on how to load parts of a framework module.
 *
 * Usage example:
 *
 * ```yaml
 * actor: AcceptanceTester
 * modules:
 *     enabled:
 *         - Symfony:
 *             part: services
 *         - Doctrine:
 *             depends: Symfony
 *         - WebDriver:
 *             url: http://example.com
 *             browser: firefox
 * ```
 *
 * If you're using Symfony with Eloquent ORM (instead of Doctrine), you can load the [`ORM` part of Laravel module](https://codeception.com/docs/modules/Laravel#Parts)
 * in addition to Symfony module.
 */
class Symfony extends Framework implements DoctrineProvider, PartedModule
{
    use BrowserAssertionsTrait;
    use CacheTrait;
    use ConsoleAssertionsTrait;
    use DoctrineAssertionsTrait;
    use DomCrawlerAssertionsTrait;
    use EventsAssertionsTrait;
    use FormAssertionsTrait;
    use HttpClientAssertionsTrait;
    use HttpKernelAssertionsTrait;
    use LoggerAssertionsTrait;
    use MailerAssertionsTrait;
    use MessengerAssertionsTrait;
    use MimeAssertionsTrait;
    use NotifierAssertionsTrait;
    use ParameterAssertionsTrait;
    use RouterAssertionsTrait;
    use SecurityAssertionsTrait;
    use ServicesAssertionsTrait;
    use SessionAssertionsTrait;
    use TimeAssertionsTrait;
    use TranslationAssertionsTrait;
    use TwigAssertionsTrait;
    use ValidatorAssertionsTrait;

    public Kernel $kernel;

    /** @var SymfonyConnector|null */
    public ?AbstractBrowser $client = null;

    /**
     * @var array{
     *     app_path:string,
     *     kernel_class:string,
     *     environment:string,
     *     debug:bool,
     *     cache_router:bool,
     *     em_service:string,
     *     rebootable_client:bool,
     *     authenticator:bool,
     *     bootstrap:bool,
     *     guard:bool
     * }
     */
    public array $config = [
        'app_path'          => 'src',
        'kernel_class'      => 'App\\Kernel',
        'environment'       => 'test',
        'debug'             => true,
        'cache_router'      => false,
        'em_service'        => 'doctrine.orm.entity_manager',
        'rebootable_client' => true,
        'authenticator'     => false,
        'bootstrap'         => false,
        'guard'             => false,
    ];

    protected ?string $kernelClass = null;

    /** @return list<string> */
    public function _parts(): array
    {
        return ['services'];
    }

    public function _initialize(): void
    {
        $this->kernelClass = $this->getKernelClass();
        $this->setXdebugMaxNestingLevel(200);

        /** @var class-string<Kernel> $kernelClass */
        $kernelClass = $this->kernelClass;
        $this->kernel = new $kernelClass(
            $this->config['environment'],
            $this->config['debug']
        );

        if ($this->config['bootstrap']) {
            $this->bootstrapEnvironment();
        }

        $this->kernel->boot();

        if ($this->config['cache_router']) {
            $this->persistPermanentService('router');
        }
    }

    /**
     * Initialize new client instance before each test.
     */
    public function _before(TestInterface $test): void
    {
        $this->state = [];

        $this->persistentServices = $this->persistentServices === []
            ? $this->permanentServices
            : [...$this->persistentServices, ...$this->permanentServices];

        $this->client = new SymfonyConnector(
            $this->kernel,
            $this->persistentServices,
            $this->config['rebootable_client']
        );

        // Hooked in only once the client is assigned: a connection persisted while
        // refreshing has to reach this client, not the one of the previous test.
        $this->client->onReboot = $this->refreshDoctrineModuleEntityManagers(...);
        $this->refreshDoctrineModuleEntityManagers();
    }

    /**
     * Update permanent services after each test.
     */
    public function _after(TestInterface $test): void
    {
        foreach ($this->permanentServices as $serviceName => $_) {
            $service = $this->getService($serviceName);
            if (is_object($service)) {
                $this->permanentServices[$serviceName] = $service;
            } else {
                unset($this->permanentServices[$serviceName]);
            }
        }
        $this->persistentServices = [];

        $this->cachedResponse = null;
        $this->cachedProfile  = null;
        $this->cachedRoutes = null;

        parent::_after($test);
    }

    /** @param array<string, string|bool> $settings */
    protected function onReconfigure(array $settings = []): void
    {
        parent::_beforeSuite($settings);
        $this->_initialize();
    }

    /**
     * Retrieve the Doctrine EntityManager.
     *
     * The EntityManager is resolved fresh from the current container on every
     * call instead of being cached, so it always matches the one the kernel
     * uses for the request in flight. After a reboot a persisted EntityManager
     * would keep an immutable ListenersInvoker bound to the old container,
     * splitting the identity map (and the security context lazy entity
     * listeners see) from the application's. Only its DBAL connection is kept
     * persistent: that preserves the open test transaction across reboots while
     * the freshly rebuilt EntityManager runs on top of it.
     *
     * If the resolved EntityManager was closed by a failed flush, it is reopened through
     * Doctrine's registry before being handed out, so one broken write does not cascade
     * through the rest of the test. Nothing is cached: the container stays the single
     * source of truth.
     *
     * @see https://github.com/Codeception/module-symfony/issues/34
     */
    public function _getEntityManager(): EntityManagerInterface
    {
        /** @var non-empty-string $emService */
        $emService = $this->config['em_service'];

        $em = $this->resolveEntityManager($emService);

        if (!$em->isOpen() && $this->resetManagerThroughRegistry(null)) {
            $em = $this->resolveEntityManager($emService);
        }

        $connection = $em->getConnection();
        if (!in_array($connection, $this->permanentServices, true)) {
            $connectionId = $this->resolveConnectionServiceId($connection);
            if ($connectionId !== null && !isset($this->permanentServices[$connectionId])) {
                $this->persistPermanentService($connectionId);
            }
        }

        return $em;
    }

    /**
     * Hands the EntityManager of the freshly booted container to every Doctrine
     * module that depends on this module.
     *
     * The Doctrine module fetches its EntityManager once and keeps it. A kernel
     * reboot empties the container it came from, so its repositories and lazy
     * listeners would be rebuilt there on a new DBAL connection outside the
     * test transaction.
     *
     * @see https://github.com/Codeception/module-symfony/issues/252
     */
    private function refreshDoctrineModuleEntityManagers(): void
    {
        foreach ($this->getModules() as $module) {
            if (!$module instanceof DoctrineModule || !$module->em instanceof EntityManagerInterface) {
                continue;
            }

            $depends = $module->_getConfig('depends');
            if (is_string($depends) && $this->hasModule($depends) && $this->getModule($depends) === $this) {
                $module->em = $this->_getEntityManager();
            }
        }
    }

    protected function getClient(): SymfonyConnector
    {
        return $this->client ?? Assert::fail('Client is not initialized');
    }

    /**
     * Find and require the Kernel class file.
     *
     * @return class-string<Kernel>
     * @throws ModuleRequireException|ReflectionException
     */
    protected function getKernelClass(): string
    {
        $kernelClass = $this->config['kernel_class'];
        $this->requireAdditionalAutoloader();

        if (class_exists($kernelClass) && is_subclass_of($kernelClass, Kernel::class)) {
            /** @var class-string<Kernel> $kernelClass */
            return $kernelClass;
        }

        /** @var string $rootDir */
        $rootDir = codecept_root_dir();
        $path    = $rootDir . $this->config['app_path'];

        if (!file_exists($path)) {
            throw new ModuleRequireException(
                self::class,
                "Can't load Kernel from {$path}.\nDirectory does not exist. Set `app_path` in your suite configuration to a valid application path."
            );
        }

        $expectedKernelPath = $path . DIRECTORY_SEPARATOR . 'Kernel.php';
        if (file_exists($expectedKernelPath)) {
            include_once $expectedKernelPath;
        } else {
            $kernelFiles = glob($path . DIRECTORY_SEPARATOR . '*Kernel.php', GLOB_NOSORT);
            if ($kernelFiles !== false) {
                foreach ($kernelFiles as $file) {
                    include_once $file;
                }
            }
        }

        if (class_exists($kernelClass, false) && is_subclass_of($kernelClass, Kernel::class)) {
            /** @var class-string<Kernel> $kernelClass */
            return $kernelClass;
        }

        throw new ModuleRequireException(
            self::class,
            "Kernel class was not found at {$path}.\nSpecify directory where file with Kernel class for your application is located with `app_path` parameter."
        );
    }

    /**
     * @throws AssertionFailedError
     */
    protected function getProfile(): ?Profile
    {
        $profiler = $this->grabCachedService(Profiler::class, ['.container.private.profiler', 'profiler']);

        if ($profiler === null) {
            return null;
        }

        try {
            $response = $this->getClient()->getResponse();
            if ($this->cachedResponse === $response) {
                return $this->cachedProfile;
            }

            $profile = $profiler->loadProfileFromResponse($response);

            $this->cachedResponse = $response;
            $this->cachedProfile  = $profile;

            return $profile;
        } catch (BadMethodCallException) {
            Assert::fail('You must perform a request before using this method.');
        }
    }

    /**
     * Set the data that will be displayed when running a test with the `--debug` flag.
     */
    protected function debugResponse(mixed $url): void
    {
        parent::debugResponse($url);

        if (!$profile = $this->getProfile()) {
            return;
        }

        $this->debugCollector($profile, DataCollectorName::SECURITY);
        $this->debugCollector($profile, DataCollectorName::MAILER);
        $this->debugCollector($profile, DataCollectorName::NOTIFIER);
        $this->debugCollector($profile, DataCollectorName::TIME);
    }

    protected function doRebootClientKernel(): void
    {
        if ($this->client instanceof SymfonyConnector) {
            $this->client->rebootKernel();
        }
    }

    /**
     * Ensure Xdebug allows deep nesting.
     */
    private function setXdebugMaxNestingLevel(int $max): void
    {
        if (!extension_loaded('xdebug')) {
            return;
        }

        if ((int) ini_get('xdebug.max_nesting_level') < $max) {
            ini_set('xdebug.max_nesting_level', (string) $max);
        }
    }

    /**
     * Bootstrap environment via tests/bootstrap.php or Dotenv.
     */
    private function bootstrapEnvironment(): void
    {
        $bootstrapFile = $this->kernel->getProjectDir() . '/tests/bootstrap.php';

        if (file_exists($bootstrapFile)) {
            include_once $bootstrapFile;
            return;
        }

        $_ENV['APP_ENV'] = $this->config['environment'];
        (new Dotenv())->bootEnv('.env');
    }

    private function debugSecurityData(SecurityDataCollector $securityCollector): void
    {
        if (!$securityCollector->isAuthenticated()) {
            $this->debugSection('User', 'Anonymous');
            return;
        }

        $roles = $securityCollector->getRoles();
        if ($roles instanceof Data) {
            $roles = $roles->getValue(true);
        }

        $scalarRoles = [];
        foreach ((array) $roles as $role) {
            if (is_scalar($role)) {
                $scalarRoles[] = (string) $role;
            }
        }
        $rolesStr = implode(',', $scalarRoles);
        $this->debugSection('User', sprintf('%s [%s]', $securityCollector->getUser(), $rolesStr));
    }

    private function debugMailerData(MessageDataCollector $messageCollector): void
    {
        $this->debugSection('Emails', sprintf('%d sent', count($messageCollector->getEvents()->getEvents())));
    }

    private function debugNotifierData(NotificationDataCollector $notificationCollector): void
    {
        $this->debugSection('Notifications', sprintf('%d sent', count($notificationCollector->getEvents()->getEvents())));
    }

    private function debugTimeData(TimeDataCollector $timeCollector): void
    {
        $this->debugSection('Time', sprintf('%.2f ms', $timeCollector->getDuration()));
    }

    private function debugCollector(Profile $profile, DataCollectorName $name): void
    {
        if (!$profile->hasCollector($name->value)) {
            return;
        }

        $collector = $profile->getCollector($name->value);
        match (true) {
            $collector instanceof SecurityDataCollector => $this->debugSecurityData($collector),
            $collector instanceof MessageDataCollector => $this->debugMailerData($collector),
            $collector instanceof NotificationDataCollector => $this->debugNotifierData($collector),
            $collector instanceof TimeDataCollector => $this->debugTimeData($collector),
            default => null,
        };
    }

    /**
     * Ensures autoloader loading of additional directories.
     * It is only required for CI jobs to run correctly.
     */
    private function requireAdditionalAutoloader(): void
    {
        /** @var string $rootDir */
        $rootDir  = codecept_root_dir();
        $autoload = $rootDir . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

        if (file_exists($autoload)) {
            include_once $autoload;
        }
    }

    /** @param non-empty-string $name */
    protected function updateClientPersistentService(string $name, ?object $service): void
    {
        if (!$this->client instanceof SymfonyConnector) {
            return;
        }

        if ($service === null) {
            unset($this->client->persistentServices[$name]);
        } else {
            $this->client->persistentServices[$name] = $service;
        }
    }
}
