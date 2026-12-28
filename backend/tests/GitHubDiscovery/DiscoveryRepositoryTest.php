<?php

declare(strict_types=1);
namespace Tests\GitHubDiscovery;
require_once __DIR__ . '/DiscoveryFixture.php';
use App\GitHub\Discovery\DiscoveryRepository;
use App\GitHub\GitHubException;
use PHPUnit\Framework\TestCase;

final class DiscoveryRepositoryTest extends TestCase
{
    use DiscoveryFixture;

    public function testMissingSessionNeverCallsApi(): void
    {
        $this->store->clear();
        try { $this->repository->get('users/octocat'); self::fail('Missing authentication accepted'); }
        catch (GitHubException $error) { self::assertSame(401, $error->status); }
        self::assertSame([], $this->requests);
    }

    public function testProfileMappingValidatesLoginAndDoesNotLeakUnknownFields(): void
    {
        $user = DiscoveryRepository::user(['login' => 'octocat', 'private_field' => 'secret', 'email' => null, 'followers' => -1]);
        self::assertArrayNotHasKey('private_field', $user);
        self::assertSame(0, $user['followers']);
        foreach ([[], ['login' => '../bad'], ['login' => []]] as $raw) {
            try { DiscoveryRepository::user($raw); self::fail('Invalid profile accepted'); }
            catch (GitHubException $error) { self::assertSame(502, $error->status); }
        }
    }
}
