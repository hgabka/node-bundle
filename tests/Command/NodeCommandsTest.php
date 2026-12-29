<?php

namespace Hgabka\NodeBundle\Tests\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Hgabka\NodeBundle\Command\FixTimestampsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversNothing
 */
class NodeCommandsTest extends TestCase
{
    public function testTheTimestampsAreFixedInOneStatement(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('executeStatement')->with($this->stringContains('update hg_node_node_translations'));
        $connection->expects($this->once())->method('commit');
        $connection->expects($this->never())->method('rollBack');
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);

        $tester = new CommandTester(new FixTimestampsCommand($em));
        $tester->execute([]);

        $this->assertStringContainsString('Updated all node translation timestamps', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testAFailedUpdateIsRolledBackAndReported(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willThrowException(new class('boom') extends Exception implements DbalException {
        });
        $connection->expects($this->once())->method('rollBack');
        $connection->expects($this->never())->method('commit');
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);

        $tester = new CommandTester(new FixTimestampsCommand($em));
        $tester->execute([]);

        $this->assertStringContainsString('An error occured while updating the node translation timestamps', $tester->getDisplay());
        $this->assertStringContainsString('boom', $tester->getDisplay());
    }
}
