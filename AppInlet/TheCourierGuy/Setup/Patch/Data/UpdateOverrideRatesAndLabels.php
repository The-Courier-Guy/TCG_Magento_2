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
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Carries custom shipping label and pricing overrides from the legacy rate codes over to their
 * replacement codes, then removes the legacy configuration.
 *
 * Every decision is made per scope (default, website, store view) so an override never moves to,
 * or overwrites, a different scope.
 *
 * Per scope, and per field set:
 * - If the replacement code already has a value in the set, the merchant configured it after the new
 *   codes were introduced, so it is kept and the legacy value is discarded.
 * - Otherwise each non-empty legacy value is copied to the replacement code, inserting the row if it
 *   does not exist yet.
 *
 * Pricing type and rate form one set, so a rate is never paired with a pricing type it was not set for.
 * All legacy rows are deleted afterwards, whether or not they were copied.
 */
class UpdateOverrideRatesAndLabels implements DataPatchInterface
{
    private const string CONFIG_PATH = 'carriers/appinlet_the_courier_guy/courier_guy_%1$s/%2$s_%1$s';

    private const array FIELD_SETS = [
        ['shipping_label_name'],
        ['pricing_type', 'custom_rate'],
    ];

    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function apply(): self
    {
        $connection = $this->resourceConnection->getConnection();
        $table      = $this->resourceConnection->getTableName('core_config_data');

        foreach (LegacyRateCodes::MAP as $legacyCode => $newCode) {
            $legacyRows = $this->fetchRowsByScope($connection, $table, $legacyCode);
            $newRows    = $this->fetchRowsByScope($connection, $table, $newCode);

            foreach ($legacyRows as $scopeKey => $legacyFields) {
                foreach (self::FIELD_SETS as $fieldSet) {
                    if ($this->hasValue($newRows[$scopeKey] ?? [], $fieldSet)) {
                        continue;
                    }

                    foreach ($fieldSet as $field) {
                        $legacyRow = $legacyFields[$field] ?? null;
                        if ($legacyRow === null || $this->isEmpty($legacyRow['value'])) {
                            continue;
                        }

                        $targetRow = $newRows[$scopeKey][$field] ?? null;
                        if ($targetRow === null) {
                            $connection->insert($table, [
                                'scope'    => $legacyRow['scope'],
                                'scope_id' => $legacyRow['scope_id'],
                                'path'     => $this->path($newCode, $field),
                                'value'    => $legacyRow['value'],
                            ]);
                        } else {
                            $connection->update(
                                $table,
                                ['value' => $legacyRow['value']],
                                ['config_id = ?' => $targetRow['config_id']]
                            );
                        }
                    }
                }

                $connection->delete(
                    $table,
                    ['config_id IN (?)' => array_column($legacyFields, 'config_id')]
                );
            }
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

    /**
     * Fetch the override rows for one rate code, indexed by "scope:scope_id" and then by field.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function fetchRowsByScope(AdapterInterface $connection, string $table, string $code): array
    {
        $fieldsByPath = [];
        foreach (array_merge(...self::FIELD_SETS) as $field) {
            $fieldsByPath[$this->path($code, $field)] = $field;
        }

        $rows = $connection->fetchAll(
            $connection->select()
                       ->from($table, ['config_id', 'scope', 'scope_id', 'path', 'value'])
                       ->where('path IN (?)', array_keys($fieldsByPath))
        );

        $indexed = [];
        foreach ($rows as $row) {
            $indexed[$row['scope'] . ':' . $row['scope_id']][$fieldsByPath[$row['path']]] = $row;
        }

        return $indexed;
    }

    /**
     * @param array<string, array{value: ?string}> $fields
     * @param string[] $fieldSet
     */
    private function hasValue(array $fields, array $fieldSet): bool
    {
        foreach ($fieldSet as $field) {
            if (isset($fields[$field]) && !$this->isEmpty($fields[$field]['value'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * "0" is a real value (for example a fixed rate of zero), so only null and blank strings count as empty.
     */
    private function isEmpty(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }

    private function path(string $code, string $field): string
    {
        return sprintf(self::CONFIG_PATH, $code, $field);
    }
}
