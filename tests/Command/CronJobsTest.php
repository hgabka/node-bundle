<?php

namespace Hgabka\NodeBundle\Tests\Command;

use Hgabka\NodeBundle\Command\CheckLinksCommand;
use Hgabka\NodeBundle\Command\CronUpdateNodeCommand;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The default schedule of the commands of the bundle, for the cron bundle. A project changes it in its own
 * configuration; these are what it gets without a word.
 *
 * @coversNothing
 */
class CronJobsTest extends TestCase
{
    public function testTheNodeCronRunsEveryHourOnTheHour(): void
    {
        $jobs = $this->jobs(CronUpdateNodeCommand::class);

        $this->assertCount(1, $jobs);
        $this->assertSame('0 * * * *', $jobs[0]->schedule);
        $this->assertTrue($jobs[0]->enabled);
        $this->assertSame('', $jobs[0]->options);
    }

    public function testTheLinkCheckRunsAtNightAndTheExternalOneOnceAWeek(): void
    {
        [$internal, $external] = $this->jobs(CheckLinksCommand::class);

        $this->assertSame(['30 3 * * *', '', true], [$internal->schedule, $internal->options, $internal->enabled]);
        $this->assertSame(['0 4 * * 0', '--external', 'hgabka:links:check --external', true], [$external->schedule, $external->options, $external->name, $external->enabled]);
        $this->assertSame('Symfony\Component\HttpClient\HttpClient', $external->requires, 'without an HTTP client there is nothing to request with');
        $this->assertGreaterThan($internal->timeout, $external->timeout, 'the slow one gets more time');
    }

    /**
     * @param class-string $class
     *
     * @return list<AsCronJob>
     */
    private function jobs(string $class): array
    {
        return array_map(static fn ($attribute): AsCronJob => $attribute->newInstance(), new ReflectionClass($class)->getAttributes(AsCronJob::class));
    }
}
