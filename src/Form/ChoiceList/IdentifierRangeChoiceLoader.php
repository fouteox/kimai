<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Form\ChoiceList;

use App\Doctrine\Identifier;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\ChoiceList\Loader\ChoiceLoaderInterface;

/**
 * Ignores submitted values that cannot be an entity ID, because they exceed the range of the ID column.
 *
 * MySQL silently finds no entity for such values, other databases (like PostgreSQL) raise an error.
 * Ignored values are unknown choices, so the field becomes invalid on all databases.
 *
 * Only used for entities with a single integer ID (see EntityIdentifierExtension), whose choice values are
 * these IDs unless a custom "choice_value" is configured.
 */
final class IdentifierRangeChoiceLoader implements ChoiceLoaderInterface
{
    public function __construct(private readonly ChoiceLoaderInterface $decoratedLoader)
    {
    }

    public function loadChoiceList(?callable $value = null): ChoiceListInterface
    {
        return $this->decoratedLoader->loadChoiceList($value);
    }

    public function loadChoicesForValues(array $values, ?callable $value = null): array
    {
        $values = array_filter($values, static fn (mixed $id): bool => !\is_string($id) || !Identifier::isOutOfRange($id));

        return $this->decoratedLoader->loadChoicesForValues($values, $value);
    }

    public function loadValuesForChoices(array $choices, ?callable $value = null): array
    {
        return $this->decoratedLoader->loadValuesForChoices($choices, $value);
    }
}
