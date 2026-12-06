<?php

namespace App\Enums;

/**
 * Spatie role names. Site-wide optional permissions for admins are in
 * App\Enums\Permission; per-game permissions live in game_admins (Phase 2).
 */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
}
