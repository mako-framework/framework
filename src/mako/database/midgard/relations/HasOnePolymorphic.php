<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\database\midgard\relations;

use mako\database\midgard\relations\traits\HasOneOrManyPolymorphicTrait;

/**
 * Has one polymorphic relation.
 *
 * @template TClass of \mako\database\midgard\ORM = \mako\database\midgard\ORM
 * @extends HasOne<TClass>
 */
class HasOnePolymorphic extends HasOne
{
	/** @use HasOneOrManyPolymorphicTrait<TClass> */
	use HasOneOrManyPolymorphicTrait;
}
