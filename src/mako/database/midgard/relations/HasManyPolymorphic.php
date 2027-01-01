<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\database\midgard\relations;

use mako\database\midgard\relations\traits\HasOneOrManyPolymorphicTrait;

/**
 * Has many polymorphic relation.
 *
 * @template TClass of \mako\database\midgard\ORM = \mako\database\midgard\ORM
 * @extends HasMany<TClass>
 */
class HasManyPolymorphic extends HasMany
{
	/** @use HasOneOrManyPolymorphicTrait<TClass> */
	use HasOneOrManyPolymorphicTrait;
}
