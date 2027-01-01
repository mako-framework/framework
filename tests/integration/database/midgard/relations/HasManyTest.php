<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\integration\database\midgard\relations;

use Generator;
use LogicException;
use mako\database\exceptions\DatabaseException;
use mako\database\midgard\relations\HasMany;
use mako\database\midgard\ResultSet;
use mako\database\query\Raw;
use mako\database\query\Subquery;
use mako\pagination\Pagination;
use mako\pagination\PaginationFactoryInterface;
use mako\tests\integration\ORMTestCase;
use mako\tests\integration\TestORM;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// --------------------------------------------------------------------------
// START CLASSES
// --------------------------------------------------------------------------

class HasManyUser extends TestORM
{
	protected string $tableName = 'users';

	public function articles()
	{
		return $this->hasMany(HasManyArticle::class, 'user_id');
	}
}

class HasManyArticle extends TestORM
{
	protected string $tableName = 'articles';
}

// --------------------------------------------------------------------------
// END CLASSES
// --------------------------------------------------------------------------

#[Group('integration')]
#[Group('integration:database')]
#[RequiresPhpExtension('pdo')]
#[RequiresPhpExtension('pdo_sqlite')]
class HasManyTest extends ORMTestCase
{
	/**
	 *
	 */
	public function testBasicHasManyRelation(): void
	{
		$user = HasManyUser::get(1);

		$articles = $user->articles;

		$this->assertInstanceOf(ResultSet::class, $articles);

		$this->assertEquals(2, count($articles));

		foreach ($articles as $article) {
			$this->assertInstanceOf(HasManyArticle::class, $article);

			$this->assertEquals($article->user_id, $user->id);
		}

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testHasManyYield(): void
	{
		$user = HasManyUser::get(1);

		$generator = $user->articles()->yield();

		$this->assertInstanceOf(Generator::class, $generator);

		foreach ($generator as $article) {
			$this->assertInstanceOf(HasManyArticle::class, $article);

			$this->assertEquals($article->user_id, $user->id);
		}

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testLazyHasManyRelation(): void
	{
		$users = (new HasManyUser)->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->articles);

			foreach ($user->articles as $article) {
				$this->assertInstanceOf(HasManyArticle::class, $article);

				$this->assertEquals($article->user_id, $user->id);
			}
		}

		$this->assertEquals(4, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" = 2', $this->connectionManager->getConnection('sqlite')->getLog()[2]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" = 3', $this->connectionManager->getConnection('sqlite')->getLog()[3]['query']);
	}

	/**
	 *
	 */
	public function testEagerHasManyRelation(): void
	{
		$users = (new HasManyUser)->including('articles')->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->articles);

			foreach ($user->articles as $article) {
				$this->assertInstanceOf(HasManyArticle::class, $article);

				$this->assertEquals($article->user_id, $user->id);
			}
		}

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "articles"."user_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testEagerHasManyRelationWithConstraint(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->where('title', '=', 'does not exist');
		}, ])->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->articles);

			$this->assertEquals(0, count($user->articles));
		}

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT * FROM "articles" WHERE "title" = \'does not exist\' AND "articles"."user_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testCreateRelated(): void
	{
		$user = HasManyUser::get(1);

		$article = new HasManyArticle;

		$article->created_at = '2014-04-30 15:02:10';

		$article->title = 'article 4';

		$article->body = 'article 4 body';

		$user->articles()->create($article);

		$this->assertEquals($article->user_id, $user->id);

		$article->delete();

		$this->assertEquals(3, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('INSERT INTO "articles" ("created_at", "title", "body", "user_id") VALUES (\'2014-04-30 15:02:10\', \'article 4\', \'article 4 body\', 1)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testWithCountOf(): void
	{
		$user = (new HasManyUser)->withCountOf('articles')->get(1);

		$this->assertEquals(2, $user->articles_count);

		$this->assertEquals('SELECT *, (SELECT COUNT(*) FROM "articles" WHERE "articles"."user_id" = "users"."id") AS "articles_count" FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);
	}

	/**
	 *
	 */
	public function testLimitPerParent(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->descending('created_at')->descending('id')->limitPerParent(1);
		}])->ascending('id')->limit(3)->all();

		$this->assertSame([2], $users[0]->articles->pluck('id'));
		$this->assertSame([3], $users[1]->articles->pluck('id'));
		$this->assertSame([], $users[2]->articles->pluck('id'));
		$this->assertSame(['id', 'user_id', 'created_at', 'title', 'body'], array_keys($users[0]->articles[0]->getRawColumnValues()));
		$this->assertFalse($users[0]->articles[0]->isModified());

		$log = $this->connectionManager->getConnection()->getLog();

		$this->assertCount(2, $log);
		$this->assertSame('SELECT * FROM "users" ORDER BY "id" ASC LIMIT 3', $log[0]['query']);
		$this->assertSame('WITH "__mako_rows" AS (SELECT "articles".*, ROW_NUMBER() OVER (PARTITION BY "articles"."user_id" ORDER BY "created_at" DESC, "id" DESC) AS "__mako_rank" FROM "articles" WHERE "articles"."user_id" IN (1, 2, 3)) SELECT * FROM "__mako_rows" WHERE "__mako_rank" <= 1 ORDER BY "user_id", "__mako_rank" ASC', $log[1]['query']);
	}

	/**
	 *
	 */
	public function testPerParentLimitWithOffsetAndBindings(): void
	{
		$connection = $this->connectionManager->getConnection();

		$connection->getPDO()->exec("INSERT INTO articles (user_id, created_at, title, body) VALUES (1, '', 'a', ''), (1, '', 'b', ''), (2, '', 'c', ''), (2, '', 'd', '')");

		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->limitPerParent(2, offset: 1)
			->select(['id', 'user_id', new Raw('? AS marker', ['ok'])])
			->where('id', '<', 7)
			->descendingRaw('CASE WHEN id = ? THEN 1 ELSE 0 END', [2])
			->descending('id');
		}])->ascending('id')->all();

		$this->assertSame([5, 4], $users[0]->articles->pluck('id'));
		$this->assertSame([3], $users[1]->articles->pluck('id'));
		$this->assertSame(['id' => 5, 'user_id' => 1, 'marker' => 'ok'], $users[0]->articles[0]->getRawColumnValues());
		$this->assertCount(2, $connection->getLog());
	}

	/**
	 *
	 */
	public function testRegularEagerLimitIsStillGlobal(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->descending('id')->limit(1);
		}])->ascending('id')->all();

		$this->assertCount(0, $users[0]->articles);
		$this->assertSame([3], $users[1]->articles->pluck('id'));
		$this->assertSame('SELECT * FROM "articles" WHERE "articles"."user_id" IN (1, 2, 3) ORDER BY "id" DESC LIMIT 1', $this->connectionManager->getConnection()->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testOrdinaryPaginationAppliesAfterPerParentPagination(): void
	{
		$connection = $this->connectionManager->getConnection();

		$connection->getPDO()->exec("INSERT INTO articles (user_id, created_at, title, body) VALUES (1, '', 'a', ''), (2, '', 'b', ''), (2, '', 'c', '')");

		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->descending('id')->limit(1)->limitPerParent(2, offset: 1)->offset(2);
		}])->ascending('id')->all();

		// The per-parent results are [2, 1] and [5, 3]. The third row overall is 5.

		$this->assertSame([], $users[0]->articles->pluck('id'));
		$this->assertSame([5], $users[1]->articles->pluck('id'));
		$this->assertSame([], $users[2]->articles->pluck('id'));
		$this->assertStringEndsWith('WHERE "__mako_rank" > 1 AND "__mako_rank" <= 3 ORDER BY "user_id", "__mako_rank" ASC LIMIT 1 OFFSET 2', $connection->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testDefaultPerParentOffsetIsIndependentOfOrdinaryOffset(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->descending('id')->offset(1)->limitPerParent(2, 1)->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([], $users[0]->articles->pluck('id'));
		$this->assertSame([3], $users[1]->articles->pluck('id'));
		$this->assertStringEndsWith('WHERE "__mako_rank" <= 1 ORDER BY "user_id", "__mako_rank" ASC LIMIT -1 OFFSET 1', $this->connectionManager->getConnection()->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testLazyLimitPerParentUsesOrdinaryLimit(): void
	{
		$articles = HasManyUser::get(1)->articles()->descending('id')->limitPerParent(1)->all();

		$this->assertSame([2], $articles->pluck('id'));
		$this->assertSame('SELECT * FROM "articles" WHERE "articles"."user_id" = 1 ORDER BY "id" DESC LIMIT 1', $this->connectionManager->getConnection()->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testLazyPerParentPaginationLeavesBuilderStateUntouched(): void
	{
		$query = HasManyUser::get(1)->articles()->descending('id')->limitPerParent(1, offset: 1);

		$this->assertNull($query->getLimit());
		$this->assertNull($query->getOffset());
		$this->assertSame([1], $query->all()->pluck('id'));
		$this->assertNull($query->getLimit());
		$this->assertNull($query->getOffset());
		$this->assertSame('SELECT * FROM "articles" WHERE "articles"."user_id" = 1 ORDER BY "id" DESC LIMIT 1 OFFSET 1', $this->connectionManager->getConnection()->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testZeroPerParentLimit(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->limitPerParent(0);
		}])->all();

		foreach ($users as $user) {
			$this->assertCount(0, $user->articles);
		}

		$this->assertCount(1, $this->connectionManager->getConnection()->getLog());
	}

	/**
	 *
	 */
	public function testDistinctPerParentLimitIsRejected(): void
	{
		$this->expectException(DatabaseException::class);

		(new HasManyUser)->including(['articles' => function ($query): void {
			$query->distinct()->limitPerParent(1);
		}])->all();
	}

	/**
	 *
	 */
	public function testLimitPerParentWithCommonTableExpression(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->with('eligible', [], new Subquery(function ($query): void {
				$query->table('articles')->select(['id'])->where('id', '>', 1);
			}))->in('id', new Subquery(function ($query): void {
				$query->table('eligible')->select(['id']);
			}))->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([2], $users[0]->articles->pluck('id'));
		$this->assertSame([3], $users[1]->articles->pluck('id'));
		$this->assertStringStartsWith('WITH "eligible" AS (SELECT "id" FROM "articles" WHERE "id" > 1), ', $this->connectionManager->getConnection()->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testLimitPerParentAcrossChunks(): void
	{
		$connection = $this->connectionManager->getConnection();

		$connection->getPDO()->exec("WITH RECURSIVE ids(id) AS (SELECT 4 UNION ALL SELECT id + 1 FROM ids WHERE id < 901) INSERT INTO users SELECT id, '', '', '' FROM ids");
		$connection->getPDO()->exec("INSERT INTO articles (user_id, created_at, title, body) VALUES (901, '', 'a', ''), (901, '', 'b', '')");

		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->descending('id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([2], $users[0]->articles->pluck('id'));
		$this->assertSame([3], $users[1]->articles->pluck('id'));
		$this->assertSame([5], $users[900]->articles->pluck('id'));
		$this->assertCount(3, $connection->getLog());
		$this->assertStringContainsString('ROW_NUMBER()', $connection->getLog()[1]['query']);
		$this->assertStringEndsWith('IN (901) ORDER BY "id" DESC LIMIT 1', $connection->getLog()[2]['query']);
	}

	/**
	 *
	 */
	public function testNegativePerParentLimitIsRejected(): void
	{
		$this->expectException(DatabaseException::class);

		(new HasManyUser)->articles()->limitPerParent(-1);
	}

	/**
	 *
	 */
	public function testNegativePerParentOffsetIsRejected(): void
	{
		$this->expectException(DatabaseException::class);

		(new HasManyUser)->articles()->limitPerParent(1, offset: -1);
	}

	/**
	 *
	 */
	public function testOverflowingPerParentRangeIsRejected(): void
	{
		$this->expectException(DatabaseException::class);

		(new HasManyUser)->articles()->limitPerParent(PHP_INT_MAX, offset: 1);
	}

	/**
	 *
	 */
	public function testLimitPerParentWithFirst(): void
	{
		$article = HasManyUser::get(1)->articles()->descending('id')->limitPerParent(1, offset: 1)->first();

		$this->assertSame(1, $article->id);
	}

	/**
	 *
	 */
	public function testLimitPerParentWithFirstOrThrow(): void
	{
		$article = HasManyUser::get(1)->articles()->descending('id')->limitPerParent(1, offset: 1)->firstOrThrow();

		$this->assertSame(1, $article->id);
	}

	/**
	 *
	 */
	public function testLimitPerParentWithYield(): void
	{
		$articles = HasManyUser::get(1)->articles()->descending('id')->limitPerParent(1, offset: 1)->yield();

		$ids = [];

		foreach ($articles as $article) {
			$ids[] = $article->id;
		}

		$this->assertSame([1], $ids);
	}

	/**
	 *
	 */
	public function testLimitPerParentWithColumns(): void
	{
		$ids = HasManyUser::get(1)->articles()->descending('id')->limitPerParent(1, offset: 1)->columns('id');

		$this->assertSame([1], $ids);
	}

	/**
	 *
	 */
	public function testLimitPerParentOfZeroWithFirst(): void
	{
		$this->assertNull(HasManyUser::get(1)->articles()->limitPerParent(0)->first());
	}

	/**
	 *
	 */
	public function testLimitPerParentOrderedBySelectedAlias(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->select(['id', 'user_id', 'title as label'])->descending('label')->ascending('id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([['id' => 2, 'user_id' => 1, 'label' => 'article 2']], $users[0]->articles->toArray());
		$this->assertSame([3], $users[1]->articles->pluck('id'));
	}

	/**
	 *
	 */
	public function testLazyLimitPerParentCombinesBothRangesOnAClone(): void
	{
		$connection = $this->connectionManager->getConnection();

		$connection->getPDO()->exec("INSERT INTO articles (user_id, created_at, title, body) VALUES (1, '', 'a', ''), (1, '', 'b', ''), (1, '', 'c', '')");

		$query = HasManyUser::get(1)->articles()->descending('id')->offset(2)->limitPerParent(3, 1)->limit(4);

		$this->assertSame([2], $query->all()->pluck('id'));
		$this->assertSame('SELECT * FROM "articles" WHERE "articles"."user_id" = 1 ORDER BY "id" DESC LIMIT 1 OFFSET 3', $connection->getLog()[1]['query']);
		$this->assertSame(2, $query->column('id'));
		$this->assertSame([2 => 'article 2'], $query->pairs('id', 'title'));
		$this->assertSame(4, $query->getLimit());
		$this->assertSame(2, $query->getOffset());

		$query->offset(PHP_INT_MAX);

		$this->assertSame([], $query->all()->pluck('id'));
		$this->assertNull($query->first());
		$this->assertCount(4, $connection->getLog());
	}

	/**
	 *
	 */
	public function testEmptyPerParentReadsDoNotRunQueries(): void
	{
		$query = HasManyUser::get(1)->articles()->limitPerParent(0);

		$this->assertCount(0, $query->all());
		$this->assertSame([], $query->columns('id'));
		$this->assertSame([], iterator_to_array($query->yield()));
		$this->assertNull($query->column('id'));
		$this->assertSame([], $query->pairs('id', 'title'));
		$this->assertNull($query->blob('body'));
		$this->assertCount(1, $this->connectionManager->getConnection()->getLog());

		$this->expectException(LogicException::class);

		$query->firstOrThrow(LogicException::class);
	}

	/**
	 *
	 */
	public function testPerParentPaginationCountsOnlyTheRequestedRange(): void
	{
		$connection = $this->connectionManager->getConnection();
		$connection->getPDO()->exec("INSERT INTO articles (user_id, created_at, title, body) VALUES (1, '', 'a', ''), (1, '', 'b', '')");

		$factory = Mockery::mock(PaginationFactoryInterface::class);
		$factory->shouldReceive('create')->twice()->with(2, 1, [])->andReturn(new Pagination(2, 1, 2), new Pagination(2, 1, 3));

		$query = Mockery::mock(HasMany::class . '[getPaginationFactory]', [$connection, HasManyUser::get(1), new HasManyArticle, 'user_id']);
		$query->shouldReceive('getPaginationFactory')->twice()->andReturn($factory);
		$query->descending('id')->limitPerParent(2, offset: 1);

		$page = $query->paginate(1);

		$this->assertSame([2], $page->pluck('id'));
		$this->assertSame(2, $page->getPagination()->items());
		$this->assertTrue($page->getPagination()->isValidPage());

		$page = $query->paginate(1);

		$this->assertCount(0, $page);
		$this->assertFalse($page->getPagination()->isValidPage());
		$this->assertCount(4, $connection->getLog());
	}

	/**
	 *
	 */
	public function testPerParentLimitPreservesUserAliasesAndCommonTableExpressions(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->with('eligible_articles', [], new Subquery(function ($query): void {
				$query->table('articles')->select(['id'])->where('id', '>', 0);
			}))->in('articles.id', new Subquery(function ($query): void {
				$query->table('eligible_articles')->select(['id']);
			}))->select(['id', new Raw('1 AS priority')])->descending('id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([2], $users[0]->articles->pluck('id'));
		$this->assertSame(['id' => 2, 'priority' => 1], $users[0]->articles[0]->getRawColumnValues());
		$this->assertSame([3], $users[1]->articles->pluck('id'));
	}

	/**
	 *
	 */
	public function testPerParentLimitPreservesASelectionWithoutTheParentKey(): void
	{
		$users = (new HasManyUser)->including(['articles' => function ($query): void {
			$query->select(['id', 'title AS user_id'])->descending('user_id')->ascending('articles.id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame(['id' => 2, 'user_id' => 'article 2'], $users[0]->articles[0]->getRawColumnValues());
		$this->assertSame(['id' => 3, 'user_id' => 'article 3'], $users[1]->articles[0]->getRawColumnValues());
	}

	/**
	 *
	 */
	public function testSingleParentUsesOrdinaryPaginationWithGroupingAndDistinct(): void
	{
		$user = HasManyUser::get(1);

		$this->assertSame([1], $user->articles()->groupBy('user_id')->limitPerParent(1)->columns('user_id'));
		$this->assertSame([1], $user->articles()->distinct()->limitPerParent(1)->offset(0)->columns('user_id'));
	}
}
