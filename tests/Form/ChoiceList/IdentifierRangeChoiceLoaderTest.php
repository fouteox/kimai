<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Form\ChoiceList;

use App\Form\ChoiceList\IdentifierRangeChoiceLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\ChoiceList\ArrayChoiceList;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\ChoiceList\Loader\ChoiceLoaderInterface;

#[CoversClass(IdentifierRangeChoiceLoader::class)]
class IdentifierRangeChoiceLoaderTest extends TestCase
{
    public function testOutOfRangeIdentifiersAreIgnored(): void
    {
        $inner = new RecordingChoiceLoader();
        $sut = new IdentifierRangeChoiceLoader($inner);

        $sut->loadChoicesForValues(['1', '99999999999', '2147483647', '2147483648', '-2147483649', 'foo']);
        self::assertSame([0 => '1', 2 => '2147483647', 5 => 'foo'], $inner->values);
    }

    public function testValueCallbackIsPassedOn(): void
    {
        $inner = new RecordingChoiceLoader();
        $sut = new IdentifierRangeChoiceLoader($inner);

        $value = fn (object $choice): string => 'id';
        $sut->loadChoicesForValues(['1'], $value);
        self::assertSame($value, $inner->value);
    }
}

final class RecordingChoiceLoader implements ChoiceLoaderInterface
{
    /** @var array<mixed> */
    public array $values = [];
    public mixed $value = null;

    public function loadChoiceList(?callable $value = null): ChoiceListInterface
    {
        return new ArrayChoiceList([]);
    }

    public function loadChoicesForValues(array $values, ?callable $value = null): array
    {
        $this->values = $values;
        $this->value = $value;

        return [];
    }

    public function loadValuesForChoices(array $choices, ?callable $value = null): array
    {
        return [];
    }
}
