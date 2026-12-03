<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Admin-side permissions. Marketplace roles are authorised by policies (ownership), not permissions. */
    public const PERMISSIONS = [
        'dashboard.view',
        'users.view', 'users.manage', 'users.suspend',
        'listings.view', 'listings.approve', 'listings.manage', 'listings.feature',
        'categories.manage', 'locations.manage', 'amenities.manage',
        'verifications.view', 'verifications.view_documents', 'verifications.decide',
        'roommates.view', 'roommates.moderate',
        'enquiries.view',
        'reports.view', 'reports.resolve',
        'plans.manage', 'payments.view', 'payments.refund', 'coupons.manage',
        'banners.manage', 'notifications.send', 'pages.manage', 'seo.manage',
        'settings.manage', 'roles.manage', 'audit.view',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $p) {
            Permission::findOrCreate($p, 'web');
        }

        foreach (['tenant', 'owner', 'pg_owner', 'agent'] as $r) {
            Role::findOrCreate($r, 'web');
        }

        // Admin: everything operational, but cannot manage roles, settings or issue refunds.
        Role::findOrCreate('admin', 'web')->syncPermissions(array_values(array_diff(self::PERMISSIONS, [
            'roles.manage', 'settings.manage', 'payments.refund',
        ])));

        // Super admin gets all permissions via Gate::before; also attach them explicitly for UI listing.
        Role::findOrCreate('super_admin', 'web')->syncPermissions(self::PERMISSIONS);
    }
}
