<?php

/*
 * Copyright (c) 2026 The Courier Guy (Pty) Ltd
 *
 * Author: App Inlet (Pty) Ltd
 *
 * Released under the GNU General Public License
 */

declare(strict_types=1);

namespace AppInlet\TheCourierGuy\Setup\Patch\Data;

use AppInlet\TheCourierGuy\Model\Config\LegacyRateCodes;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class UpdateExcludeRateCodes implements DataPatchInterface
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function apply(): self
    {
        $connection = $this->resourceConnection->getConnection();
        $table      = $this->resourceConnection->getTableName('core_config_data');

        $rows = $connection->fetchAll(
            $connection->select()
                       ->from($table, ['config_id', 'value'])
                       ->where('path = ?', 'carriers/appinlet_the_courier_guy/excluderates')
        );

        foreach ($rows as $row) {
            $rates = array_filter(explode(',', (string)$row['value']));

            $updatedRates = array_map(LegacyRateCodes::replace(...), $rates);

            if ($rates === $updatedRates) {
                continue;
            }

            $connection->update(
                $table,
                ['value' => implode(',', array_unique($updatedRates))],
                ['config_id = ?' => $row['config_id']]
            );
        }

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
