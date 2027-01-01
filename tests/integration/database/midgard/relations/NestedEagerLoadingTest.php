<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\integration\database\midgard\relations;

use mako\database\midgard\ResultSet;
use mako\tests\integration\ORMTestCase;
use mako\tests\integration\TestORM;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// --------------------------------------------------------------------------
// START CLASSES
// --------------------------------------------------------------------------

class NestedEagerLoadingUser extends TestORM
{
	protected string $tableName = 'users';

	public function articles()
	{
		return $this->hasMany(NestedEagerLoadingArticle::class, 'user_id');
	}
}

class NestedEagerLoadingArticle extends TestORM
{
	protected string $tableName = 'articles';

	public function comments()
	{
		return $this->hasMany(NestedEagerLoadingComment::class, 'article_id');
	}
}

class NestedEagerLoadingComment extends TestORM
{
	protected string $tableName = 'article_comments';
}

// --------------------------------------------------------------------------
// END CLASSES
// --------------------------------------------------------------------------

#[Group('integration')]
#[Group('integration:database')]
#[RequiresPhpExtension('pdo')]
#[RequiresPhpExtension('pdo_sqlite')]
class NestedEagerLoadingTest extends ORMTestCase
{
	/**
	 *
	 */
	public function testNestedEagerLoading(): void
	{
		$users = (new NestedEagerLoadingUser)->including(['articles', 'articles.comments'])->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->articles);

			foreach ($user->articles as $article) {
				$this->assertInstanceOf(NestedEagerLoadingArticle::class, $article);

				$this->assertEquals($article->user_id, $user->id);

				$this->assertInstanceOf(ResultSet::class, $article->comments);

				foreach ($article->comments as $comment) {
					$this->assertInstanceOf(NestedEagerLoadingComment::class, $comment);

					$this->assertEquals($comment->article_id, $article->id);
				}
			}
		}

		$this->assertEquals(3, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);

		$this->assertEquals('SELECT * FROM "article_comments" WHERE "article_comments"."article_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[2]['query']);
	}

	/**
	 *
	 */
	public function testConstrainedRelationCountsAcrossEagerLoadingChunks(): void
	{
		$connection = $this->connectionManager->getConnection();
		$pdo = $connection->getPDO();

		$pdo->exec("WITH RECURSIVE ids(id) AS (SELECT 4 UNION ALL SELECT id + 1 FROM ids WHERE id < 901) INSERT INTO users SELECT id, '', '', '' FROM ids");
		$pdo->exec('UPDATE articles SET user_id = 901 WHERE id = 3');

		$users = (new NestedEagerLoadingUser)->including(['articles' => function ($query): void {
			$query->withCountOf(['comments' => function ($query): void {
				$query->where('user_id', '>', 1);
			}])->ascending('id');
		}])->ascending('id')->all();

		$this->assertSame([1, 0], $users[0]->articles->pluck('comments_count'));
		$this->assertSame([1], $users[900]->articles->pluck('comments_count'));
		$this->assertCount(3, $connection->getLog());
	}

	/**
	 *
	 */
	public function testNestedEagerLoadingWithConstraints(): void
	{
		$users = (new NestedEagerLoadingUser)->including(['articles', 'articles.comments' => function ($query): void {
			$query->where('comment', '=', 'does not exist');
		}, ])->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->articles);

			foreach ($user->articles as $article) {
				$this->assertInstanceOf(NestedEagerLoadingArticle::class, $article);

				$this->assertEquals($article->user_id, $user->id);

				$this->assertInstanceOf(ResultSet::class, $article->comments);

				$this->assertEquals(0, count($article->comments));
			}
		}

		$this->assertEquals(3, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);

		$this->assertEquals('SELECT * FROM "article_comments" WHERE "comment" = \'does not exist\' AND "article_comments"."article_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[2]['query']);
	}

	/**
	 *
	 */
	public function testNestedIncludesUseOnlyTheLimitedChildren(): void
	{
		$users = (new NestedEagerLoadingUser)->including(['articles' => function ($query): void {
			$query->withCountOf('comments')->limitPerParent(1);
		}, 'articles.comments'])->ascending('id')->all();

		$this->assertSame(2, $users[0]->articles[0]->comments_count);
		$this->assertSame([1, 2], $users[0]->articles[0]->comments->pluck('id'));
		$this->assertSame([4], $users[1]->articles[0]->comments->pluck('id'));

		$log = $this->connectionManager->getConnection()->getLog();

		$this->assertCount(3, $log);
		$this->assertStringContainsString('ORDER BY "articles"."id" ASC', $log[1]['query']);
		$this->assertSame('SELECT * FROM "article_comments" WHERE "article_comments"."article_id" IN (1, 3)', $log[2]['query']);
	}

	/**
	 *
	 */
	public function testLimitPerParentOrderedByRelationCount(): void
	{
		$users = (new NestedEagerLoadingUser)->including(['articles' => function ($query): void {
			$query->withCountOf('comments')->descending('comments_count')->descending('id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([1], $users[0]->articles->pluck('id'));
		$this->assertSame(2, $users[0]->articles[0]->comments_count);
	}

	/**
	 *
	 */
	public function testLimitPerParentOrdersByConstrainedRelationCountsAcrossChunks(): void
	{
		$connection = $this->connectionManager->getConnection();
		$pdo = $connection->getPDO();

		$pdo->exec("WITH RECURSIVE ids(id) AS (SELECT 4 UNION ALL SELECT id + 1 FROM ids WHERE id < 901) INSERT INTO users SELECT id, '', '', '' FROM ids");
		$pdo->exec('UPDATE articles SET user_id = 901 WHERE id = 3');

		$users = (new NestedEagerLoadingUser)->including(['articles' => function ($query): void {
			$query->select(['id'])->withCountOf(['comments as replies' => function ($query): void {
				$query->where('user_id', '>', 1);
			}])->where('articles.id', '>', 0)
			->descending('replies')
			->descendingRaw('CASE WHEN articles.id = ? THEN 1 ELSE 0 END', [2])
			->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame(['id' => 1, 'replies' => 1], $users[0]->articles[0]->getRawColumnValues());
		$this->assertSame(['id' => 3, 'replies' => 1], $users[900]->articles[0]->getRawColumnValues());

		$log = $connection->getLog();

		$this->assertCount(3, $log);
		$this->assertSame(1, substr_count($log[1]['query'], 'SELECT COUNT(*)'));
	}
}
