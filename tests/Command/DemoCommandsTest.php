<?php

namespace Hgabka\NodeBundle\Tests\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Hgabka\NodeBundle\Command\DemoCleanCommand;
use Hgabka\NodeBundle\Command\DemoLoadCommand;
use Hgabka\NodeBundle\Demo\DemoException;
use Hgabka\NodeBundle\Demo\DemoGenerator;
use Hgabka\NodeBundle\Demo\DemoOptions;
use Hgabka\NodeBundle\Demo\DemoPlan;
use Hgabka\NodeBundle\Demo\DemoPurger;
use Hgabka\NodeBundle\Demo\DemoReport;
use Hgabka\NodeBundle\Demo\Lorem;
use Hgabka\NodeBundle\Demo\PlannedPage;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoEntity;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoPage;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversNothing
 */
class DemoCommandsTest extends TestCase
{
    public function testTheOptionsBecomeTheOptionsOfTheRun(): void
    {
        $given = null;
        $generator = $this->createStub(DemoGenerator::class);
        $generator->method('plan')->willReturnCallback(function (DemoOptions $options) use (&$given): DemoPlan {
            $given = $options;

            return $this->plan($options);
        });
        $generator->method('build')->willReturn(new DemoReport());

        $tester = $this->load($generator);
        $status = $tester->execute(['--pages' => 'App\Page:4,App\Other', '--parent' => '7', '--locales' => 'hu', '--parts' => '2-5', '--seed' => '42', '--run' => 'chk', '--offline' => true, '--creator' => 'boss', '--no-media' => true, '--ignore-child-types' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertSame([['class' => 'App\Page', 'count' => 4], ['class' => 'App\Other', 'count' => 1]], $given->pages);
        $this->assertSame(7, $given->parent, 'a number is an id');
        $this->assertSame(['hu'], $given->locales);
        $this->assertSame([2, 5, 42, 'chk', 'boss'], [$given->minParts, $given->maxParts, $given->seed, $given->runId, $given->creator]);
        $this->assertSame([false, false, true], [$given->online, $given->media, $given->ignoreChildTypes]);
    }

    public function testTheDefaults(): void
    {
        $given = null;
        $generator = $this->createStub(DemoGenerator::class);
        $generator->method('plan')->willReturnCallback(function (DemoOptions $options) use (&$given): DemoPlan {
            $given = $options;

            return $this->plan($options);
        });
        $generator->method('build')->willReturn(new DemoReport());

        $this->load($generator)->execute(['--pages' => 'App\Page:1'], ['interactive' => false]);

        $this->assertSame('homepage', $given->parent);
        $this->assertSame(['hu', 'en'], $given->locales, 'every enabled language');
        $this->assertSame([1, 3, null, true, 'admin', false, true], [$given->minParts, $given->maxParts, $given->seed, $given->online, $given->creator, $given->ignoreChildTypes, $given->media]);
        $this->assertMatchesRegularExpression('/^\d{6}-[0-9a-f]{4}$/', $given->runId);
    }

    public function testADryRunShowsThePlanAndMakesNothing(): void
    {
        $generator = $this->createMock(DemoGenerator::class);
        $generator->method('plan')->willReturnCallback(fn (DemoOptions $options): DemoPlan => $this->plan($options));
        $generator->expects($this->never())->method('build');

        $tester = $this->load($generator);
        $status = $tester->execute(['--pages' => 'App\Page:1', '--run' => 'chk', '--dry-run' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString('demo-chk-1', $tester->getDisplay());
        $this->assertStringContainsString('Első | First', $tester->getDisplay());
        $this->assertStringContainsString('Dry run', $tester->getDisplay());
    }

    public function testTheReportAndHowToCleanAreShown(): void
    {
        $report = new DemoReport();
        $report->add('pages', 3);
        $report->add('translations', 6);
        $report->add('pageparts', 11);
        $report->add('images', 3);
        $generator = $this->createStub(DemoGenerator::class);
        $generator->method('plan')->willReturnCallback(fn (DemoOptions $options): DemoPlan => $this->plan($options));
        $generator->method('build')->willReturn($report);

        $tester = $this->load($generator);
        $tester->execute(['--pages' => 'App\Page:1', '--run' => 'chk'], ['interactive' => false]);

        $this->assertStringContainsString('3 pages (6 translations), 11 pageparts, 3 demo images', $tester->getDisplay());
        $this->assertStringContainsString('hgabka:demo:clean --run=chk', $tester->getDisplay());
    }

    public function testAProblemOfTheRunIsShownAndFails(): void
    {
        $generator = $this->createStub(DemoGenerator::class);
        $generator->method('plan')->willThrowException(new DemoException('There is no page "x" to put the demo pages under'));

        $tester = $this->load($generator);
        $status = $tester->execute(['--pages' => 'App\Page:1'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString('There is no page "x"', $tester->getDisplay());
    }

    public function testWithoutPagesOrWithABadRangeItFails(): void
    {
        $generator = $this->createMock(DemoGenerator::class);
        $generator->expects($this->never())->method('plan');
        $tester = $this->load($generator);

        $this->assertSame(Command::FAILURE, $tester->execute([], ['interactive' => false]));
        $this->assertStringContainsString('Which pages?', $tester->getDisplay());
        $this->assertSame(Command::FAILURE, $tester->execute(['--pages' => 'App\Page:1', '--parts' => 'a-b'], ['interactive' => false]));
        $this->assertStringContainsString('is not a number of pageparts', $tester->getDisplay());
    }

    public function testTheProdEnvironmentIsRefusedWithoutForce(): void
    {
        $generator = $this->createMock(DemoGenerator::class);
        $generator->expects($this->never())->method('plan');

        $tester = $this->load($generator, 'prod');

        $this->assertSame(Command::FAILURE, $tester->execute(['--pages' => 'App\Page:1'], ['interactive' => false]));
        $this->assertStringContainsString('prod environment', $tester->getDisplay());
    }

    public function testAForcedRunInProdAndADryRunAreAllowed(): void
    {
        $generator = $this->createStub(DemoGenerator::class);
        $generator->method('plan')->willReturnCallback(fn (DemoOptions $options): DemoPlan => $this->plan($options));
        $generator->method('build')->willReturn(new DemoReport());
        $tester = $this->load($generator, 'prod');

        $this->assertSame(Command::SUCCESS, $tester->execute(['--pages' => 'App\Page:1', '--force' => true], ['interactive' => false]));
        $this->assertSame(Command::SUCCESS, $tester->execute(['--pages' => 'App\Page:1', '--dry-run' => true], ['interactive' => false]));
    }

    public function testTheListShowsThePageTypes(): void
    {
        $metadata = [new ClassMetadata(DemoPage::class), new ClassMetadata(DemoEntity::class)];
        $factory = $this->createStub(ClassMetadataFactory::class);
        $factory->method('getAllMetadata')->willReturn($metadata);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getMetadataFactory')->willReturn($factory);

        $tester = $this->load($this->createStub(DemoGenerator::class), 'dev', $em);
        $status = $tester->execute(['--list' => true]);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString(DemoPage::class, $tester->getDisplay());
        $this->assertStringNotContainsString(DemoEntity::class, $tester->getDisplay(), 'only the pages');
    }

    public function testACleanTellsWhatItRemoved(): void
    {
        $purger = $this->createMock(DemoPurger::class);
        $purger->expects($this->exactly(2))->method('purge')->willReturnCallback(fn (?string $run, bool $dryRun = false): DemoReport => $this->report(3, 3));

        $tester = $this->clean($purger);
        $status = $tester->execute([], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString('3 pages (with the ones under them), 6 translations, 6 versions, 15 pageparts, 3 demo images', $tester->getDisplay());
        $this->assertStringContainsString('Removed: 3 pages', $tester->getDisplay());
    }

    public function testACleanOfARunAsksForThatRun(): void
    {
        $runs = [];
        $purger = $this->createStub(DemoPurger::class);
        $purger->method('purge')->willReturnCallback(function (?string $run) use (&$runs): DemoReport {
            $runs[] = $run;

            return $this->report(1);
        });

        $this->clean($purger)->execute(['--run' => 'chk1'], ['interactive' => false]);

        $this->assertSame(['chk1', 'chk1'], $runs, 'the count and the removal');
    }

    public function testADryRunOfTheCleanRemovesNothing(): void
    {
        $purger = $this->createMock(DemoPurger::class);
        $purger->expects($this->once())->method('purge')->with(null, true)->willReturn($this->report(2));

        $tester = $this->clean($purger);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true], ['interactive' => false]));
        $this->assertStringContainsString('Dry run', $tester->getDisplay());
    }

    public function testWhenThereIsNothingToCleanItSaysSo(): void
    {
        $purger = $this->createMock(DemoPurger::class);
        $purger->expects($this->once())->method('purge')->willReturn($this->report(0));

        $tester = $this->clean($purger);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--run' => 'zz'], ['interactive' => false]));
        $this->assertStringContainsString('No demo content of the run "zz"', $tester->getDisplay());
    }

    public function testOnlyTheImagesLeftAreCleanedToo(): void
    {
        // the pages went with an earlier --run clean, the images are still there
        $purger = $this->createMock(DemoPurger::class);
        $purger->expects($this->exactly(2))->method('purge')->willReturn($this->report(0, 3));

        $tester = $this->clean($purger);
        $tester->execute([], ['interactive' => false]);

        $this->assertStringContainsString('3 demo images', $tester->getDisplay());
    }

    public function testTheCleanIsRefusedInProdWithoutForce(): void
    {
        $purger = $this->createMock(DemoPurger::class);
        $purger->expects($this->never())->method('purge');

        $tester = $this->clean($purger, 'prod');

        $this->assertSame(Command::FAILURE, $tester->execute([], ['interactive' => false]));
    }

    public function testTheCleanAsksBeforeItRemoves(): void
    {
        $purger = $this->createMock(DemoPurger::class);
        $purger->expects($this->once())->method('purge')->with(null, true)->willReturn($this->report(2));

        $tester = $this->clean($purger);
        $tester->setInputs(['no']);
        $tester->execute([], ['interactive' => true]);

        $this->assertStringContainsString('Remove them for good?', $tester->getDisplay());
        $this->assertStringNotContainsString('Removed:', $tester->getDisplay());
    }

    private function plan(DemoOptions $options): DemoPlan
    {
        $pages = [new PlannedPage(DemoPage::class, $options->prefix() . '1', ['hu' => 'Első', 'en' => 'First'])];

        return new DemoPlan($options, new Node()->setId(1)->setInternalName('homepage'), $pages, new Lorem(1));
    }

    private function load(DemoGenerator $generator, string $environment = 'dev', ?EntityManagerInterface $em = null): CommandTester
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);

        return new CommandTester(new DemoLoadCommand($generator, $em ?? $this->createStub(EntityManagerInterface::class), $utils, $environment));
    }

    private function clean(DemoPurger $purger, string $environment = 'dev'): CommandTester
    {
        return new CommandTester(new DemoCleanCommand($purger, $environment));
    }

    private function report(int $nodes, int $images = 0): DemoReport
    {
        $report = new DemoReport();
        $report->add('nodes', $nodes);
        $report->add('translations', $nodes * 2);
        $report->add('versions', $nodes * 2);
        $report->add('pageparts', $nodes * 5);
        $report->add('images', $images);

        return $report;
    }
}
