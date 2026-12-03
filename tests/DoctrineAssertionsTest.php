<?php

declare(strict_types=1);

namespace Tests;

use Codeception\Module\Symfony\DoctrineAssertionsTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\AssertionFailedError;
use Tests\App\Doctrine\TestManagerRegistry;
use Tests\App\Entity\User;
use Tests\App\Repository\UserRepository;
use Tests\App\Repository\UserRepositoryInterface;
use Tests\Support\CodeceptTestCase;

final class DoctrineAssertionsTest extends CodeceptTestCase
{
    use DoctrineAssertionsTrait;

    public function testDontSeeDuplicateQueries(): void
    {
        $this->client->request('GET', '/');

        $this->dontSeeDuplicateQueries();
    }

    public function testDontSeeDuplicateQueriesDetectsDuplicates(): void
    {
        $this->client->request('GET', '/?duplicateQueries=1');

        $this->expectException(AssertionFailedError::class);
        $this->dontSeeDuplicateQueries();
    }

    public function testGrabEntityManager(): void
    {
        $this->assertSame($this->_getEntityManager(), $this->grabEntityManager());
    }

    public function testGrabNumRecords(): void
    {
        $this->assertSame(1, $this->grabNumRecords(User::class));
    }

    public function testGrabRepository(): void
    {
        $this->assertInstanceOf(UserRepository::class, $this->grabRepository(User::class));
        $this->assertInstanceOf(UserRepository::class, $this->grabRepository(UserRepository::class));
        $this->assertInstanceOf(UserRepository::class, $this->grabRepository($this->grabRepository(User::class)->findOneBy(['email' => 'john_doe@gmail.com'])));
        $this->assertInstanceOf(UserRepository::class, $this->grabRepository(UserRepositoryInterface::class));
    }

    public function testResolveConnectionServiceId(): void
    {
        $this->assertSame(
            'doctrine.dbal.default_connection',
            $this->resolveConnectionServiceId($this->_getEntityManager()->getConnection())
        );

        /** @var Connection $otherConnection */
        $otherConnection = $this->grabService('doctrine.dbal.other_connection');
        $this->assertSame('doctrine.dbal.other_connection', $this->resolveConnectionServiceId($otherConnection));
    }

    public function testSeeNumQueriesIsLessThan(): void
    {
        $this->client->request('GET', '/');

        $this->seeNumQueriesIsLessThan(3);
    }

    public function testResetDoctrineManager(): void
    {
        $em = $this->grabEntityManager();
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'john_doe@gmail.com']);
        $this->assertTrue($em->contains($user));

        $this->resetDoctrineManager();
        $this->assertFalse($this->grabEntityManager()->contains($user));

        /** @var TestManagerRegistry $registry */
        $registry = $this->grabService('doctrine');
        $this->grabEntityManager()->close();
        $this->resetDoctrineManager();

        $this->assertSame(1, $registry->resets);
        $this->assertTrue($this->grabEntityManager()->isOpen());
    }

    public function testSeeNumRecords(): void
    {
        $this->seeNumRecords(1, User::class);
    }

    public function testSeeDoctrineSchemaIsValid(): void
    {
        $this->seeDoctrineSchemaIsValid();
    }
}
