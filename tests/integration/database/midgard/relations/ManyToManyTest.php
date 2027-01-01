<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\integration\database\midgard\relations;

use Generator;
use mako\database\exceptions\DatabaseException;
use mako\database\midgard\ResultSet;
use mako\tests\integration\ORMTestCase;
use mako\tests\integration\TestORM;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// --------------------------------------------------------------------------
// START CLASSES
// --------------------------------------------------------------------------

class ManyToManyUser extends TestORM
{
	protected string $tableName = 'users';

	public function groups()
	{
		return $this->manyToMany(ManyToManyGroup::class, 'user_id', 'groups_users', 'group_id');
	}
}

class ManyToManyGroup extends TestORM
{
	protected string $tableName = 'groups';

	public function users()
	{
		return $this->manyToMany(ManyToManyUser::class, 'group_id', 'groups_users', 'user_id');
	}
}

// --------------------------------------------------------------------------
// END CLASSES
// --------------------------------------------------------------------------

#[Group('integration')]
#[Group('integration:database')]
#[RequiresPhpExtension('pdo')]
#[RequiresPhpExtension('pdo_sqlite')]
class ManyToManyTest extends ORMTestCase
{
	/**
	 *
	 */
	public function testBasicManyToManyRelation1(): void
	{
		$user = ManyToManyUser::get(1);

		$groups = $user->groups;

		$this->assertInstanceOf(ResultSet::class, $groups);

		$this->assertEquals(2, count($groups));

		foreach ($groups as $group) {
			$this->assertInstanceOf(ManyToManyGroup::class, $group);
		}

		$this->assertEquals('admin', $groups[0]->name);

		$this->assertEquals('user', $groups[1]->name);

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".* FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testManyToManyYield(): void
	{
		$user = ManyToManyUser::get(1);

		$generator = $user->groups()->yield();

		$this->assertInstanceOf(Generator::class, $generator);

		$count = 0;

		foreach ($generator as $group) {
			$this->assertInstanceOf(ManyToManyGroup::class, $group);

			$count++;
		}

		$this->assertEquals(2, $count);

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".* FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testBasicManyToManyRelation2(): void
	{
		$group = ManyToManyGroup::get(1);

		$users = $group->users;

		$this->assertInstanceOf(ResultSet::class, $users);

		$this->assertEquals(1, count($users));

		foreach ($users as $user) {
			$this->assertInstanceOf(ManyToManyUser::class, $user);
		}

		$this->assertEquals('foo', $users[0]->username);

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "groups" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "users".* FROM "users" INNER JOIN "groups_users" ON "groups_users"."user_id" = "users"."id" WHERE "groups_users"."group_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testManyToManyWithExtraColumns(): void
	{
		$user = ManyToManyUser::get(1);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertInstanceOf(ResultSet::class, $groups);

		$this->assertEquals(2, count($groups));

		foreach ($groups as $group) {
			$this->assertInstanceOf(ManyToManyGroup::class, $group);
		}

		$this->assertEquals('foobar', $groups[0]->extra);

		$this->assertNull($groups[1]->extra);

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".*, "groups_users"."extra" FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testManyToManyWithExtraColumnsWithAlias(): void
	{
		$user = ManyToManyUser::get(1);

		$groups = $user->groups()->alongWith(['extra as additional'])->all();

		$this->assertInstanceOf(ResultSet::class, $groups);

		$this->assertEquals(2, count($groups));

		foreach ($groups as $group) {
			$this->assertInstanceOf(ManyToManyGroup::class, $group);
		}

		$this->assertEquals('foobar', $groups[0]->additional);

		$this->assertNull($groups[1]->additional);

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".*, "groups_users"."extra" AS "additional" FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testManyToManyAggregateWithExtraColumns(): void
	{
		$user = ManyToManyUser::get(1);

		$groups = $user->groups()->alongWith(['extra'])->count();

		$this->assertEquals(2, $groups);

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT COUNT(*) FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testLazyHasManyRelation(): void
	{
		$users = (new ManyToManyUser)->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->groups);

			foreach ($user->groups as $group) {
				$this->assertInstanceOf(ManyToManyGroup::class, $group);
			}
		}

		$this->assertEquals(4, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".* FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 1', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);

		$this->assertEquals('SELECT "groups".* FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 2', $this->connectionManager->getConnection('sqlite')->getLog()[2]['query']);

		$this->assertEquals('SELECT "groups".* FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = 3', $this->connectionManager->getConnection('sqlite')->getLog()[3]['query']);
	}

	/**
	 *
	 */
	public function testEagerHasManyRelation(): void
	{
		$users = (new ManyToManyUser)->including('groups')->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->groups);

			foreach ($user->groups as $group) {
				$this->assertInstanceOf(ManyToManyGroup::class, $group);
			}
		}

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".*, "groups_users"."user_id" AS "__mako_foreign_key" FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testEagerLoadingPreservesColumnsNamedAfterTheJunctionForeignKey(): void
	{
		$connection = $this->connectionManager->getConnection();
		$pdo = $connection->getPDO();

		$pdo->exec('ALTER TABLE "groups" ADD COLUMN "user_id" INTEGER');
		$pdo->exec('UPDATE "groups" SET "user_id" = CASE WHEN "id" = 1 THEN 2 ELSE 1 END');

		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->alongWith(['extra as additional'])->ascending('groups.id');
		}])->ascending('id')->all();

		$this->assertSame([1, 2], $users[0]->groups->pluck('id'));
		$this->assertSame([2], $users[1]->groups->pluck('id'));
		$this->assertSame(['id' => 1, 'name' => 'admin', 'user_id' => 2, 'additional' => 'foobar'], $users[0]->groups[0]->getRawColumnValues());
		$this->assertSame(1, $users[1]->groups[0]->user_id);
		$this->assertCount(2, $connection->getLog());
	}

	/**
	 *
	 */
	public function testEagerLoadingPreservesExplicitJunctionAliases(): void
	{
		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->alongWith(['extra as user_id'])->ascending('groups.id');
		}])->ascending('id')->all();

		$this->assertSame(['id' => 1, 'name' => 'admin', 'user_id' => 'foobar'], $users[0]->groups[0]->getRawColumnValues());
		$this->assertSame([2], $users[1]->groups->pluck('id'));
	}

	/**
	 *
	 */
	public function testEagerHasManyRelationWithConstraint(): void
	{
		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->where('name', '=', 'does not exist');
		}, ])->ascending('id')->all();

		foreach ($users as $user) {
			$this->assertInstanceOf(ResultSet::class, $user->groups);

			$this->assertEquals(0, count($user->groups));
		}

		$this->assertEquals(2, count($this->connectionManager->getConnection('sqlite')->getLog()));

		$this->assertEquals('SELECT * FROM "users" ORDER BY "id" ASC', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);

		$this->assertEquals('SELECT "groups".*, "groups_users"."user_id" AS "__mako_foreign_key" FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "name" = \'does not exist\' AND "groups_users"."user_id" IN (1, 2, 3)', $this->connectionManager->getConnection('sqlite')->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testLinkAndUnlinkUsingId(): void
	{
		$user = ManyToManyUser::get(3);

		$group = ManyToManyGroup::get(1);

		$this->assertEquals(1, count($user->groups()->all()));

		$this->assertEquals(1, count($group->users()->all()));

		$user->groups()->link($group->id);

		$this->assertEquals(2, count($user->groups()->all()));

		$this->assertEquals(2, count($group->users()->all()));

		$user->groups()->unlink($group->id);

		$this->assertEquals(1, count($user->groups()->all()));

		$this->assertEquals(1, count($group->users()->all()));

		$group->users()->link($user->id);

		$this->assertEquals(2, count($user->groups()->all()));

		$this->assertEquals(2, count($group->users()->all()));

		$group->users()->unlink($user->id);

		$this->assertEquals(1, count($user->groups()->all()));

		$this->assertEquals(1, count($group->users()->all()));
	}

	/**
	 *
	 */
	public function testUnlinkWithWhere(): void
	{
		$user = ManyToManyUser::get(1);

		$this->assertSame(2, $user->groups()->count());

		$user->groups()->where('extra', '=', 'foobar')->unlink(1);

		$this->assertSame(1, $user->groups()->count());

		$queries = $this->connectionManager->getConnection('sqlite')->getLog();

		$this->assertSame('DELETE FROM "groups_users" WHERE "extra" = \'foobar\' AND "user_id" = 1 AND "group_id" IN (1)', $queries[2]['query']);
	}

	/**
	 *
	 */
	public function testLinkAndUnlinkUsingModel(): void
	{
		$user = ManyToManyUser::get(3);

		$group = ManyToManyGroup::get(1);

		$this->assertEquals(1, count($user->groups()->all()));

		$this->assertEquals(1, count($group->users()->all()));

		$user->groups()->link($group);

		$this->assertEquals(2, count($user->groups()->all()));

		$this->assertEquals(2, count($group->users()->all()));

		$user->groups()->unlink($group);

		$this->assertEquals(1, count($user->groups()->all()));

		$this->assertEquals(1, count($group->users()->all()));

		$group->users()->link($user);

		$this->assertEquals(2, count($user->groups()->all()));

		$this->assertEquals(2, count($group->users()->all()));

		$group->users()->unlink($user);

		$this->assertEquals(1, count($user->groups()->all()));

		$this->assertEquals(1, count($group->users()->all()));
	}

	/**
	 *
	 */
	public function testLinkAndUnlinkUsingArrayOfIds(): void
	{
		$user = ManyToManyUser::get(3);

		$group1 = ManyToManyGroup::get(1);
		$group2 = ManyToManyGroup::get(4);

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->link([$group1->id, $group2->id]);

		$this->assertEquals(3, count($user->groups()->all()));

		$user->groups()->unlink([$group1->id, $group2->id]);

		$this->assertEquals(1, count($user->groups()->all()));
	}

	/**
	 *
	 */
	public function testLinkAndUnlinkUsingArrayOfModels(): void
	{
		$user = ManyToManyUser::get(3);

		$group1 = ManyToManyGroup::get(1);
		$group2 = ManyToManyGroup::get(4);

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->link([$group1, $group2]);

		$this->assertEquals(3, count($user->groups()->all()));

		$user->groups()->unlink([$group1, $group2]);

		$this->assertEquals(1, count($user->groups()->all()));
	}

	/**
	 *
	 */
	public function testSynchronizeUsingArrayOfIds(): void
	{
		$user = ManyToManyUser::get(3);

		$group1 = ManyToManyGroup::get(1);
		$group2 = ManyToManyGroup::get(2);
		$group3 = ManyToManyGroup::get(4);

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->synchronize([$group1->id, $group2->id, $group3->id]);

		$this->assertEquals(3, count($user->groups()->all()));

		$user->groups()->synchronize([$group2->id]);

		$this->assertEquals(1, count($user->groups()->all()));
	}

	/**
	 *
	 */
	public function testLinkWithSameAttributes(): void
	{
		$user = ManyToManyUser::get(3);

		$group1 = ManyToManyGroup::get(1);
		$group2 = ManyToManyGroup::get(4);

		//

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->link([$group1->id, $group2->id], ['extra' => 'barfoo']);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(3, count($groups));

		$this->assertSame('barfoo', $groups[1]->extra);
		$this->assertSame('barfoo', $groups[2]->extra);

		$user->groups()->unlink([$group1->id, $group2->id]);

		$this->assertEquals(1, count($user->groups()->all()));

		//

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->link([$group1->id, $group2->id], ['extra' => 'barfoo']);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(3, count($groups));

		$this->assertSame('barfoo', $groups[1]->extra);
		$this->assertSame('barfoo', $groups[2]->extra);

		$user->groups()->unlink([$group1->id, $group2->id], ['extra' => 'foobar']);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(3, count($groups));

		$user->groups()->unlink([$group1->id, $group2->id], ['extra' => 'barfoo']);

		$this->assertEquals(1, count($user->groups()->all()));
	}

	/**
	 *
	 */
	public function testLinkWithDifferentAttributes(): void
	{
		$user = ManyToManyUser::get(3);

		$group1 = ManyToManyGroup::get(1);
		$group2 = ManyToManyGroup::get(4);

		//

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->link([$group1->id, $group2->id], [['extra' => 'barfoo'], ['extra' => 'bazbax']]);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(3, count($groups));

		$this->assertSame('barfoo', $groups[1]->extra);
		$this->assertSame('bazbax', $groups[2]->extra);

		$user->groups()->unlink([$group1->id, $group2->id]);

		$this->assertEquals(1, count($user->groups()->all()));

		//

		$this->assertEquals(1, count($user->groups()->all()));

		$user->groups()->link([$group1->id, $group2->id], [['extra' => 'barfoo'], ['extra' => 'bazbax']]);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(3, count($groups));

		$this->assertSame('barfoo', $groups[1]->extra);
		$this->assertSame('bazbax', $groups[2]->extra);

		$user->groups()->unlink([$group1->id, $group2->id], [['extra' => 'foobar'], ['extra' => 'baxbaz']]);

		$this->assertEquals(3, count($user->groups()->all()));

		$user->groups()->unlink([$group1->id, $group2->id], [['extra' => 'barfoo'], ['extra' => 'bazbax']]);

		$this->assertEquals(1, count($user->groups()->all()));
	}

	/**
	 *
	 */
	public function testUpdateLink(): void
	{
		$user = ManyToManyUser::get(1);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(2, count($groups));

		$this->assertSame('foobar', $groups[0]->extra);
		$this->assertSame(null, $groups[1]->extra);

		$user->groups()->updateLink([$groups[0], $groups[1]], ['extra' => 'barfoo']);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertSame('barfoo', $groups[0]->extra);
		$this->assertSame('barfoo', $groups[1]->extra);

		$user->groups()->updateLink([$groups[0], $groups[1]], [['extra' => 'foobar'], ['extra' => null]]);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertSame('foobar', $groups[0]->extra);
		$this->assertSame(null, $groups[1]->extra);
	}

	/**
	 *
	 */
	public function testUpdateLinkWithWheres(): void
	{
		$user = ManyToManyUser::get(1);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertEquals(2, count($groups));

		$this->assertSame('foobar', $groups[0]->extra);
		$this->assertSame(null, $groups[1]->extra);

		$user->groups()->where('extra', '=', 'foobar')->updateLink([$groups[0], $groups[1]], ['extra' => 'barfoo']);

		$groups = $user->groups()->alongWith(['extra'])->all();

		$this->assertSame('barfoo', $groups[0]->extra);
		$this->assertSame(null, $groups[1]->extra);

		$queries = $this->connectionManager->getConnection('sqlite')->getLog();

		$this->assertSame('UPDATE "groups_users" SET "extra" = \'barfoo\' WHERE "extra" = \'foobar\' AND "user_id" = 1 AND "group_id" = 2', $queries[3]['query']);
	}

	/**
	 *
	 */
	public function testWithCountOf(): void
	{
		$user = (new ManyToManyUser)->withCountOf('groups')->get(1);

		$this->assertEquals(2, $user->groups_count);

		$this->assertEquals('SELECT *, (SELECT COUNT(*) FROM "groups" INNER JOIN "groups_users" ON "groups_users"."group_id" = "groups"."id" WHERE "groups_users"."user_id" = "users"."id") AS "groups_count" FROM "users" WHERE "id" = 1 LIMIT 1', $this->connectionManager->getConnection('sqlite')->getLog()[0]['query']);
	}

	/**
	 *
	 */
	public function testLimitPerParentWithJunctionColumns(): void
	{
		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->alongWith(['extra as additional'])->ascending('groups.id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame([1], $users[0]->groups->pluck('id'));
		$this->assertSame([2], $users[1]->groups->pluck('id'));
		$this->assertSame([2], $users[2]->groups->pluck('id'));
		$this->assertSame(['id' => 1, 'name' => 'admin', 'additional' => 'foobar'], $users[0]->groups[0]->getRawColumnValues());

		$log = $this->connectionManager->getConnection()->getLog();

		$this->assertCount(2, $log);
		$this->assertStringContainsString('PARTITION BY "groups_users"."user_id" ORDER BY "groups"."id" ASC', $log[1]['query']);
	}

	/**
	 *
	 */
	public function testPerParentOffsetSkipsRowsForEachJunctionKey(): void
	{
		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->descending('groups.id')->limitPerParent(1, 1);
		}])->ascending('id')->all();

		$this->assertSame([1], $users[0]->groups->pluck('id'));
		$this->assertSame([], $users[1]->groups->pluck('id'));
		$this->assertSame([], $users[2]->groups->pluck('id'));
	}

	/**
	 *
	 */
	public function testLazyLoadingRejectsLimitPerParent(): void
	{
		$groups = ManyToManyUser::get(1)->groups();

		$this->expectException(DatabaseException::class);

		$groups->limitPerParent(1);
	}

	/**
	 *
	 */
	public function testLimitPerParentWithASingleParent(): void
	{
		$user = ManyToManyUser::get(1);

		$user->include(['groups' => function ($query): void {
			$query->limitPerParent(1, offset: 1);
		}]);

		$this->assertSame([['id' => 2, 'name' => 'user']], $user->groups->toArray());
		$this->assertStringEndsWith('ORDER BY "groups"."id" ASC LIMIT 1 OFFSET 1', $this->connectionManager->getConnection()->getLog()[1]['query']);
	}

	/**
	 *
	 */
	public function testEmptyPerParentRangeSkipsNestedIncludes(): void
	{
		$users = (new ManyToManyUser)->all();

		$users->include(['groups' => function ($query): void {
			$query->limitPerParent(1, offset: 2);
		}, 'groups.users']);

		foreach ($users as $user) {
			$this->assertCount(0, $user->groups);
		}

		$this->assertCount(2, $this->connectionManager->getConnection()->getLog());
	}

	/**
	 *
	 */
	public function testLimitPerParentWithMatchingColumnNamesOnBothTables(): void
	{
		$pdo = $this->connectionManager->getConnection()->getPDO();

		$pdo->exec('ALTER TABLE "groups" ADD COLUMN "user_id" INTEGER');
		$pdo->exec('UPDATE "groups" SET "user_id" = CASE WHEN "id" = 1 THEN 2 ELSE 1 END');

		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->ascending('groups.id')->limitPerParent(1);
		}])->ascending('id')->limit(2)->all();

		$this->assertSame([1], $users[0]->groups->pluck('id'));
		$this->assertSame([2], $users[1]->groups->pluck('id'));
		$this->assertSame(2, $users[0]->groups[0]->user_id);
		$this->assertSame(1, $users[1]->groups[0]->user_id);
	}

	/**
	 *
	 */
	public function testEagerLoadingRejectsZeroLimitWithLimitPerParent(): void
	{
		$this->expectException(DatabaseException::class);

		(new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->limitPerParent(1)->limit(0);
		}])->all();
	}

	/**
	 *
	 */
	public function testLimitPerParentOrdersByAnAliasedJunctionColumn(): void
	{
		$users = (new ManyToManyUser)->including(['groups' => function ($query): void {
			$query->alongWith(['extra as priority'])->descendingNullsLast('priority')->descending('groups.id')->limitPerParent(1);
		}])->ascending('id')->all();

		$this->assertSame(['id' => 1, 'name' => 'admin', 'priority' => 'foobar'], $users[0]->groups[0]->getRawColumnValues());
		$this->assertSame([2], $users[1]->groups->pluck('id'));
	}
}
