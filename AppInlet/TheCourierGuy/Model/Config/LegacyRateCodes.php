<?php

/*
 * Copyright (c) 2026 The Courier Guy (Pty) Ltd
 *
 * Author: App Inlet (Pty) Ltd
 *
 * Released under the GNU General Public License
 */

declare(strict_types=1);

namespace AppInlet\TheCourierGuy\Model\Config;

/**
 * Legacy The Courier Guy service level codes and the codes that replaced them.
 *
 * Single source of truth for the checkout guard and the data patches that migrate
 * merchant configuration from the legacy codes.
 */
final class LegacyRateCodes
{
    public const array MAP = [
        'LOX'  => 'LPP', // Local Priority Parcel
        'LOF'  => 'LPF', // Local Priority Flyer
        'OVN'  => 'PRI', // Priority
        'OVNR' => 'PRIR', // Priority Regional
        'LSE'  => 'LSP', // Local Sameday Parcel
    ];

    /**
     * Return the replacement code for a legacy code, or the code unchanged.
     */
    public static function replace(string $code): string
    {
        return self::MAP[$code] ?? $code;
    }
}
