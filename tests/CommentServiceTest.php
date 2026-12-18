<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\CommentService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class CommentServiceTest extends TestCase
{
    public function testCommentLifecycleVotesAndSelfDelete(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $comments = new CommentService($pdo);

        $this->assertCount(1, $comments->listForEvent(1));
        $this->assertFalse($comments->add(1, 2, '   ', '2026-12-18 09:05:00')['ok']);

        $added = $comments->add(1, 2, 'Initial comment', '2026-12-18 09:05:00');
        $this->assertTrue($added['ok']);
        $cid = (int) $added['comment_id'];

        $this->assertFalse($comments->edit($cid, 2, '', '2026-12-18 09:06:00')['ok']);
        $this->assertFalse($comments->edit($cid, 1, 'Hijack', '2026-12-18 09:06:00')['ok']);
        $this->assertTrue($comments->edit($cid, 2, 'Updated body', '2026-12-18 09:06:00')['ok']);
        $list = $comments->listForEvent(1);
        $this->assertSame('Updated body', $list[0]['body']);

        // Voting
        $this->assertFalse($comments->vote($cid, 1, 'bad')['ok']);
        $this->assertFalse($comments->vote(999, 1, 'like')['ok']);
        $this->assertSame(1, $comments->vote($cid, 1, 'like')['likes']);
        $switched = $comments->vote($cid, 1, 'dislike');
        $this->assertSame(0, $switched['likes']);
        $this->assertSame(1, $switched['dislikes']);
        $this->assertSame(0, $comments->vote($cid, 1, 'dislike')['dislikes']);

        // Delete: unauthorized non-admin fails, self-delete succeeds, admin delete missing fails
        $this->assertFalse($comments->delete($cid, 99, false)['ok']);
        $this->assertTrue($comments->delete($cid, 2, false)['ok']);
        $this->assertCount(1, $comments->listForEvent(1));
        $this->assertFalse($comments->delete(999, 1, true)['ok']);
        $this->assertTrue($comments->delete(1, 1, true)['ok']);
    }

    public function testAddCommentOnMissingEventFails(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $comments = new CommentService($pdo);
        $res = $comments->add(9999, 2, 'Orphan comment', '2026-12-18 10:00:00');
        $this->assertFalse($res['ok']);
    }
}
