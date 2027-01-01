<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\database\midgard\relations;

use Closure;
use mako\database\midgard\relations\traits\LimitPerParentTrait;
use mako\database\midgard\ResultSet;
use Override;

use function count;

/**
 * Has many relation.
 *
 * @template TClass of \mako\database\midgard\ORM = \mako\database\midgard\ORM
 * @extends HasOneOrMany<TClass>
 */
class HasMany extends HasOneOrMany
{
	use LimitPerParentTrait;

	/**
	 * Alias used for matching when the caller selects specific columns.
	 */
	protected const string PARENT_KEY_ALIAS = '__mako_parent';

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	protected function eagerCriterion(array $keys): static
	{
		if ($this->perParentLimit !== null && count($keys) > 1) {
			$key = $this->getForeignKey();

			$this->parentPartition = ["{$this->table}.{$key}", $this->columns === ['*'] ? $key : static::PARENT_KEY_ALIAS];
		}

		return parent::eagerCriterion($keys);
	}

	/**
	 * Eager loads related records and matches them with their originating records.
	 */
	public function eagerLoad(array &$results, string $relation, ?Closure $criteria, array $includes): void
	{
		$this->model->setIncludes($includes);

		$grouped = [];

		if ($criteria !== null) {
			$criteria($this);
		}

		$foreignKey = $this->getForeignKey();

		// A custom selection may omit the foreign key or give another column its name

		$aliasParentKey = $this->perParentLimit !== null && $this->columns !== ['*'];

		if ($aliasParentKey) {
			$this->columns[] = "{$this->table}.{$foreignKey} AS " . static::PARENT_KEY_ALIAS;
			$foreignKey = static::PARENT_KEY_ALIAS;
		}

		foreach ($this->eagerLoadChunked($this->keys($results)) as $related) {
			$grouped[$related->getRawColumnValue($foreignKey)][] = $related;

			if ($aliasParentKey) {
				unset($related->{$foreignKey});
			}
		}

		foreach ($results as $result) {
			$result->setRelated($relation, $this->createResultSet($grouped[$result->getPrimaryKeyValue()] ?? []));
		}
	}

	/**
	 * Fetches a related result set from the database.
	 */
	#[Override]
	protected function fetchRelated(): ResultSet
	{
		return $this->all();
	}
}
