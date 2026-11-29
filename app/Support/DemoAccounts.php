<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * The one-click demo accounts offered on the login page (APP_DEMO=true): one per
 * staff role plus a customer. They are separate from real accounts and have no
 * usable password, so they can only be entered through the demo buttons.
 */
class DemoAccounts
{
    public const CUSTOMER = 'customer';

    private const CUSTOMER_EMAIL = 'demo.customer@example.com';

    private const STAFF = [
        'super_admin' => ['username' => 'demo', 'name' => 'Demo Admin', 'label' => 'Super admin'],
        'admin' => ['username' => 'demo_admin', 'name' => 'Demo Owner', 'label' => 'Admin'],
        'branch_manager' => ['username' => 'demo_manager', 'name' => 'Demo Manager', 'label' => 'Branch manager'],
        'cashier' => ['username' => 'demo_cashier', 'name' => 'Demo Cashier', 'label' => 'Cashier'],
        'staff' => ['username' => 'demo_staff', 'name' => 'Demo Staff', 'label' => 'Staff'],
        'rider' => ['username' => 'demo_rider', 'name' => 'Demo Rider', 'label' => 'Rider'],
    ];

    /**
     * APP_DEMO alone answers only this machine and the local network. A public
     * server also needs APP_DEMO_PUBLIC, so one flag left on by mistake opens nothing.
     */
    public static function allowed(Request $request): bool
    {
        return config('app.demo')
            && (config('app.demo_public') || IpUtils::checkIp((string) $request->ip(), IpUtils::PRIVATE_SUBNETS));
    }

    /**
     * @return array<string, string> account key => button label
     */
    public static function options(): array
    {
        return array_map(fn (array $account): string => $account['label'], self::STAFF)
            + [self::CUSTOMER => 'Customer'];
    }

    public static function staff(string $role): ?User
    {
        $account = self::STAFF[$role];
        $branchId = null;

        if (! in_array($role, ['super_admin', 'admin'], true)) {
            $branchId = self::branchId();

            if (! $branchId) {
                return null;
            }
        }

        $user = User::withTrashed()->firstOrNew(['username' => $account['username']]);

        // Testers can edit or delete these accounts, so put them back each time.
        $user->fill([
            'name' => $account['name'],
            'role' => $role,
            'access' => self::access($role),
            'status' => 'active',
            'branch_id' => $branchId,
            'password' => Str::random(40),
        ]);
        $user->deleted_at = null;
        $user->save();

        return $user;
    }

    public static function customer(): ?Customer
    {
        $customer = Customer::withTrashed()->firstOrNew(['email' => self::CUSTOMER_EMAIL]);
        $branchId = $customer->branch_id ?: self::branchId();

        if (! $branchId) {
            return null;
        }

        $customer->fill([
            'branch_id' => $branchId,
            'name' => 'Demo Customer',
            // No mobile number, so testing never texts a stranger.
            'phone' => null,
            'address' => $customer->address ?: 'Demo address',
            'billing_type' => $customer->billing_type ?: 'regular',
            'is_active' => true,
            'password' => Str::random(40),
            'registered_at' => $customer->registered_at ?: now(),
        ]);
        $customer->deleted_at = null;
        $customer->save();

        return $customer;
    }

    private static function branchId(): ?int
    {
        return Branch::query()->where('is_active', true)->orderBy('id')->value('id');
    }

    private static function access(string $role): array
    {
        return match ($role) {
            'super_admin', 'admin' => Menu::assignableKeysForRole($role),
            // The same menus UserSeeder gives these roles.
            'branch_manager' => ['dashboard', 'customers', 'services', 'job_orders', 'pickup_requests', 'riders', 'cycles', 'employees', 'payments', 'receivables', 'expenses', 'accounts_payable', 'petty_cash', 'inventory', 'attendance', 'reports', 'sms_logs', 'settings'],
            'cashier' => ['dashboard', 'customers', 'job_orders', 'pickup_requests', 'riders', 'cycles', 'payments', 'receivables'],
            'staff' => ['dashboard', 'job_orders', 'cycles'],
            default => [],
        };
    }
}
