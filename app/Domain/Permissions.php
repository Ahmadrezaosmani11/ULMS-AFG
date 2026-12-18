<?php

declare(strict_types=1);

namespace Ulms\Domain;

/** Role → permission map from config/permissions.php (SRS 3.1). A user's permissions are the union over all roles. */
final class Permissions
{
    /** @var array<string,list<string>>|null */
    private static ?array $map = null;

    /** @return array<string,list<string>> role code => permission codes */
    public static function map(): array
    {
        if (self::$map === null) {
            /** @var array<string,list<string>> $m */
            $m = require ULMS_ROOT . '/config/permissions.php';
            self::$map = $m;
        }
        return self::$map;
    }

    /** @param list<string> $roles @return list<string> */
    public static function forRoles(array $roles): array
    {
        $out = [];
        foreach ($roles as $r) {
            foreach (self::map()[$r] ?? [] as $p) {
                $out[$p] = true;
            }
        }
        return array_keys($out);
    }

    /** Every permission code that exists (used by the route sweep test). @return list<string> */
    public static function all(): array
    {
        $out = [];
        foreach (self::map() as $perms) {
            foreach ($perms as $p) {
                $out[$p] = true;
            }
        }
        return array_keys($out);
    }
}
