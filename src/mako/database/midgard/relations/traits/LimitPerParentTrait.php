<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\database\midgard\relations\traits;

use Generator;
use mako\database\exceptions\DatabaseException;
use mako\database\exceptions\NotFoundException;
use mako\database\midgard\ORM;
use mako\database\midgard\relations\Relation;
use mako\database\query\Query;
use mako\database\query\Raw;
use mako\database\query\ResultSet;
use mako\database\query\Subquery;
use mako\database\query\values\out\ValueWithAliasInterface;
use Override;

use function count;
use function is_array;
use function is_string;
use function max;
use function min;
use function strripos;
use function substr;
use function trim;

/**
 * Per-parent limits for to-many relations.
 *
 * @phpstan-require-extends Relation
 */
trait LimitPerParentTrait
{
	/**
	 * Alias for the CTE used when ordering by selected aliases.
	 */
	protected const string INPUT_ALIAS = '__mako_input';

	/**
	 * Alias for the CTE containing the ranked rows.
	 */
	protected const string ROWS_ALIAS = '__mako_rows';

	/**
	 * Alias for the per-parent row number.
	 */
	protected const string RANK_ALIAS = '__mako_rank';

	/**
	 * Prefix for internal aliases used by ordering expressions.
	 */
	protected const string ORDER_ALIAS_PREFIX = '__mako_order_';

	/**
	 * Per parent limit.
	 */
	protected ?int $perParentLimit = null;

	/**
	 * Per parent offset.
	 */
	protected int $perParentOffset = 0;

	/**
	 * @var array{string, string}|null qualified parent column and its name in the result
	 */
	protected ?array $parentPartition = null;

	/**
	 * Skips $offset records and returns up to $limit records per parent.
	 * Ordering defaults to the primary key. Include a unique tie-breaker when
	 * specifying an order.
	 *
	 * Multi-parent batches use CTEs and ROW_NUMBER(). Ordinary limit() and offset()
	 * apply afterwards, in parent key and row number order within each batch.
	 * The __mako_ prefix is reserved for internal columns and aliases.
	 *
	 * @return $this
	 */
	public function limitPerParent(int $limit, int $offset = 0): static
	{
		if ($limit < 0 || $offset < 0 || $limit > PHP_INT_MAX - $offset) {
			throw new DatabaseException('The per-parent limit and offset must be non-negative and their sum must fit in an integer.');
		}

		$this->perParentLimit = $limit;
		$this->perParentOffset = $offset;

		return $this;
	}

	/**
	 * Combine the two ranges on a copy. An empty range needs no query.
	 */
	protected function limitedQuery(): ?static
	{
		$skip = max(0, $this->offset ?? 0);

		$remaining = $this->perParentLimit - $skip;

		if ($remaining <= 0 || $this->limit === 0) {
			return null;
		}

		$query = clone $this;

		$query->perParentLimit = null;
		$query->limit = $this->limit > 0 ? min($this->limit, $remaining) : $remaining;
		$query->offset = ($this->perParentOffset + $skip) ?: null;

		if ($query->orderings === [] && !$query->distinct && $query->setOperations === []) {
			$query->ascending($query->groupings ?: "{$this->table}.{$this->model->getPrimaryKey()}");
		}

		return $query;
	}

	/**
	 * A window cannot refer to aliases defined in the same SELECT. Only add
	 * an input CTE if the ordering actually uses one of those aliases.
	 */
	protected function orderedAliases(): array
	{
		$aliases = [];

		foreach ($this->getColumns() as $column) {
			if ($column instanceof Raw) {
				$column = $column->getSql();
			}

			if (is_string($column) && ($as = strripos($column, ' AS ')) !== false) {
				$aliases[trim(substr($column, $as + 4), ' "`[]')] = true;
			}
			elseif (
				($column instanceof Subquery || $column instanceof ValueWithAliasInterface)
				&& ($alias = $column->getAlias()) !== null
			) {
				$aliases[$alias] = true;
			}
		}

		if ($aliases === []) {
			return [];
		}

		foreach ($this->orderings as $order) {
			foreach ((array) $order['column'] as $column) {
				if (is_string($column) && isset($aliases[$column])) {
					return $aliases;
				}
			}
		}

		return [];
	}

	/**
	 * Keep joined columns and raw expressions in their original scope when
	 * ordering by a selected alias, including a withCountOf() subquery.
	 *
	 * @return array{Query, list<string>}
	 */
	protected function projectOrderings(Query $source, array $aliases): array
	{
		$ranked = $this->newInstance()->table(static::INPUT_ALIAS)->select([static::INPUT_ALIAS . '.*']);
		$hidden = [];

		foreach ($this->orderings as $order) {
			$columns = (array) $order['column'];

			foreach ($columns as $index => $column) {
				if (is_string($column) && isset($aliases[$column])) {
					continue;
				}

				$alias = static::ORDER_ALIAS_PREFIX . count($hidden);

				$source->columns[] = $column instanceof Raw
					? new Raw("{$column->getSql()} AS {$this->compiler->escapeIdentifier($alias)}", $column->getParameters())
					: "{$column} AS {$alias}";

				$hidden[] = $alias;
				$columns[$index] = $alias;
			}

			$order['column'] = is_array($order['column']) ? $columns : $columns[0];
			$ranked->orderings[] = $order;
		}

		return [$ranked, $hidden];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function asSubquery(Query $source): Subquery
	{
		return new Subquery(static function (&$query) use ($source): void {
			$query = $source->inSubqueryContext();
		}, providesBuilderInstance: true);
	}

	/**
	 * Rank only eligible rows. Existing CTEs and ordinary pagination stay outside.
	 */
	protected function rankedRows(array $fetchMode): array
	{
		if (
			$this->distinct
			|| $this->groupings !== []
			|| $this->havings !== []
			|| $this->setOperations !== []
			|| $this->lock !== null
		) {
			throw new DatabaseException('Per-parent limits cannot be combined with DISTINCT, grouping, set operations or locks.');
		}

		[$column, $key] = $this->parentPartition;

		$hidden = [];

		$outer = $this->newInstance()->table(static::ROWS_ALIAS);

		$source = clone $this;

		$source->prefix = null;
		$source->limit = $source->offset = null;
		$source->commonTableExpressions = $outer->getCommonTableExpressions();

		$outer->commonTableExpressions = $this->commonTableExpressions;
		$outer->prefix = $this->prefix;
		$outer->limit = $this->limit;
		$outer->offset = $this->offset;

		if ($source->columns === ['*']) {
			$source->select(["{$this->table}.*"]);
		}

		if ($source->orderings === []) {
			$source->ascending("{$this->table}.{$this->model->getPrimaryKey()}");
		}
		elseif (($aliases = $this->orderedAliases()) !== []) {
			[$projected, $hidden] = $this->projectOrderings($source, $aliases);

			$outer->with(static::INPUT_ALIAS, [], $this->asSubquery($source->clearOrderings()));
			$source = $projected;
			$column = $key;
		}

		['sql' => $sql, 'params' => $params] = $source->compiler->rowNumber($column, static::RANK_ALIAS);

		$source->columns[] = new Raw($sql, $params);

		$hidden[] = static::RANK_ALIAS;

		$outer->with(static::ROWS_ALIAS, [], $this->asSubquery($source->clearOrderings()));

		if ($this->perParentOffset > 0) {
			$outer->where(static::RANK_ALIAS, '>', $this->perParentOffset);
		}

		$outer->where(static::RANK_ALIAS, '<=', $this->perParentOffset + $this->perParentLimit)->ascending([$key, static::RANK_ALIAS]);

		$results = $outer->fetchAll(false, ...$fetchMode);

		foreach ($results as &$row) {
			foreach ($hidden as $name) {
				unset($row[$name]);
			}
		}

		unset($row);

		return $results;
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	protected function fetchAll(bool $returnResultSet, mixed ...$fetchMode): array|ResultSet
	{
		if ($this->perParentLimit === null) {
			return parent::fetchAll($returnResultSet, ...$fetchMode);
		}

		if ($this->parentPartition === null) {
			$rows = $this->limitedQuery()?->fetchAll(false, ...$fetchMode) ?? [];
		}
		else {
			$rows = $this->perParentLimit === 0 || $this->limit === 0 ? [] : $this->rankedRows($fetchMode);
		}

		return $returnResultSet ? $this->createResultSet($rows) : $rows;
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function first(): ?ORM
	{
		return $this->perParentLimit === null ? parent::first() : $this->limitedQuery()?->first();
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function firstOrThrow(string $exception = NotFoundException::class): ORM
	{
		return $this->perParentLimit === null ? parent::firstOrThrow($exception) : $this->first() ?? throw new $exception;
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function yield(): Generator
	{
		yield from $this->perParentLimit === null ? parent::yield() : $this->limitedQuery()?->yield() ?? [];
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function column(?string $column = null): mixed
	{
		return $this->perParentLimit === null ? parent::column($column) : $this->limitedQuery()?->column($column);
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function columns(?string $column = null): array
	{
		return $this->perParentLimit === null ? parent::columns($column) : $this->limitedQuery()?->columns($column) ?? [];
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function pairs(string $key, string $value): array
	{
		return $this->perParentLimit === null ? parent::pairs($key, $value) : $this->limitedQuery()?->pairs($key, $value) ?? [];
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function blob(string $column)
	{
		return $this->perParentLimit === null ? parent::blob($column) : $this->limitedQuery()?->blob($column);
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	protected function paginationCount(): int
	{
		if ($this->perParentLimit === null) {
			return parent::paginationCount();
		}

		if ($this->perParentLimit === 0) {
			return 0;
		}

		$query = clone $this;

		$query->perParentLimit = $query->limit = $query->offset = null;

		return min($this->perParentLimit, max(0, $query->paginationCount() - $this->perParentOffset));
	}
}
