<?php

declare(strict_types=1);

namespace App\Services\Chat\Parsers\Normalizers;

trait AliasChainTrait
{
    /**
     * Get the first defined value from a list of aliases.
     *
     * @param array $data The data array to search
     * @param array $aliases The alias chain to probe
     * @return mixed The first defined value found, or null
     */
    protected function firstOf(array $data, array $aliases)
    {
        foreach ($aliases as $alias) {
            if (array_key_exists($alias, $data) && $data[$alias] !== '' && $data[$alias] !== null) {
                return $data[$alias];
            }
        }
        return null;
    }
}