<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\CommentService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class CommentServiceTest extends TestCase
{
    private PDO $pdo;
    private CommentService $comments;

    protected function setUp(): void
    {
        $this->pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($this->pdo);
        Database::seedDefaults($this->pdo, '2026-12-18 09:00:00');
        $this->comments = new CommentService($this->pdo);
    }

    public function testCrudAndVoting(): void
    {
        $now = '2026-12-18 10:00:00';
        $this->assertFalse($this->comments->add(1, 2, '   ', $now)['ok']);
        $added = $this->comments->add(1, 2, 'Great session setup.', $now);
        $this->assertTrue($added['ok']);
        $cid = (int) $added['comment_id'];

        $this->assertCount(2, $this->comments->listForEvent(1));

        // Edit
        $this->assertFalse($this->comments->edit($cid, 2, '', $now)['ok']);
        $this->assertFalse($this->comments->edit($cid, 1, 'Hijack', $now)['ok']);
        $this->assertTrue($this->comments->edit($cid, 2, 'Updated note.', $now)['ok']);

        // Vote
        $this->assertFalse($this->comments->vote($cid, 1, 'bad')['ok']);
        $this->assertFalse($this->comments->vote(9999, 1, 'like')['ok']);
        $this->assertSame(1, $this->comments->vote($cid, 1, 'like')['likes']);
        $this->assertSame(1, $this->comments->vote($cid, 1, 'dislike')['dislikes']);
        $this->assertSame(0, $this->comments->vote($cid, 1, 'dislike')['dislikes']);

        // Delete
        $this->assertFalse($this->comments->delete(9999, 1, true)['ok']);
        $this->assertFalse($this->comments->delete($cid, 99, false)['ok']);
        $this->assertTrue($this->comments->delete($cid, 1, true)['ok']);
    }
}
