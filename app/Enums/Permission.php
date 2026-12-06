<?php

namespace App\Enums;

/**
 * Optional site-wide permissions that can be granted to an Admin (PLAN.md §3).
 * Super Admins pass every check via Gate::before.
 */
enum Permission: string
{
    case UsersApprove = 'users.approve';
    case UsersManage = 'users.manage';
    case UsersExport = 'users.export';

    public function label(): string
    {
        return match ($this) {
            self::UsersApprove => 'Approve or reject users',
            self::UsersManage => 'Edit, rename, ban or delete users',
            self::UsersExport => 'Export users / WhatsApp list',
        };
    }
}
