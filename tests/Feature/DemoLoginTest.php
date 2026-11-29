<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Support\DemoAccounts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_login_is_hidden_and_refused_when_the_flag_is_off(): void
    {
        config(['app.demo' => false]);

        $this->get(route('login'))->assertOk()->assertDontSee('Demo login');
        $this->post(route('login.demo'))->assertNotFound();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'demo']);
    }

    public function test_demo_login_signs_in_as_one_demo_super_admin_when_the_flag_is_on(): void
    {
        config(['app.demo' => true]);

        $this->get(route('login'))->assertOk()->assertSee('Demo login');

        $this->post(route('login.demo'))->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->isSuperAdmin());
        $this->assertSame('demo', auth()->user()->username);

        // A second use reuses the same account.
        auth()->logout();
        $this->post(route('login.demo'))->assertRedirect(route('dashboard'));
        $this->assertSame(1, User::where('username', 'demo')->count());
    }

    public function test_demo_login_is_refused_from_a_public_address_even_with_the_flag_on(): void
    {
        config(['app.demo' => true]);

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->post(route('login.demo'))->assertNotFound();
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->post(route('login.demo'))->assertRedirect(route('dashboard'));
    }

    public function test_the_public_flag_opens_demo_login_to_public_addresses_only_with_demo_on(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);

        config(['app.demo' => true, 'app.demo_public' => false]);
        $this->get(route('login'))->assertOk()->assertDontSee('Demo login');

        config(['app.demo' => false, 'app.demo_public' => true]);
        $this->get(route('login'))->assertOk()->assertDontSee('Demo login');
        $this->post(route('login.demo'))->assertNotFound();

        config(['app.demo' => true, 'app.demo_public' => true]);
        $this->get(route('login'))->assertOk()->assertSee('Demo login');
        $this->post(route('login.demo'))->assertRedirect(route('dashboard'));
    }

    public function test_every_demo_button_signs_in_as_its_own_role_and_the_first_page_opens(): void
    {
        config(['app.demo' => true]);
        $branch = Branch::create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);

        $page = $this->get(route('login'))->assertOk();

        foreach (DemoAccounts::options() as $account => $label) {
            $page->assertSee(route('login.demo', $account), false)->assertSee($label);

            $response = $this->post(route('login.demo', $account));
            $guard = $account === DemoAccounts::CUSTOMER ? 'customer' : 'web';

            $response->assertRedirect(match ($account) {
                'rider' => route('rider.index'),
                'customer' => route('customer.bookings.index'),
                default => route('dashboard'),
            });
            $this->assertAuthenticated($guard);

            if ($guard === 'web') {
                $user = auth('web')->user();
                $this->assertSame($account, $user->role);
                $this->assertSame(in_array($account, ['super_admin', 'admin'], true) ? null : $branch->id, $user->branch_id);
            }

            $this->assertLessThan(400, $this->get($response->headers->get('Location'))->getStatusCode(), $account);

            auth($guard)->logout();
            $this->flushSession();
        }

        $this->assertNull(Customer::firstOrFail()->phone);
    }

    public function test_unknown_accounts_are_refused_and_branch_roles_need_a_branch(): void
    {
        config(['app.demo' => true]);

        $this->post(route('login.demo', 'owner'))->assertNotFound();

        foreach (['cashier', 'rider', 'customer'] as $account) {
            $this->from(route('login'))->post(route('login.demo', $account))
                ->assertRedirect(route('login'))->assertSessionHasErrors('login');
        }

        $this->assertGuest('web');
        $this->assertGuest('customer');
    }

    public function test_a_demo_account_changed_or_deleted_by_a_tester_is_restored(): void
    {
        config(['app.demo' => true]);
        Branch::create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);

        $user = DemoAccounts::staff('cashier');
        $user->update(['role' => 'super_admin', 'status' => 'inactive']);
        $user->delete();

        $this->post(route('login.demo', 'cashier'))->assertRedirect(route('dashboard'));
        $this->assertSame('cashier', auth()->user()->role);
        $this->assertSame(1, User::withTrashed()->where('username', 'demo_cashier')->count());
    }

    public function test_demo_login_never_sets_a_remember_cookie_or_follows_a_posted_redirect(): void
    {
        config(['app.demo' => true]);
        Branch::create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);

        $this->post(route('login.demo', 'customer'), ['remember' => 1, 'redirect_to' => 'https://evil.example'])
            ->assertRedirect(route('customer.bookings.index'))
            ->assertCookieMissing(auth('customer')->getRecallerName());
    }

    public function test_the_demo_account_has_no_usable_password(): void
    {
        config(['app.demo' => true]);
        $this->post(route('login.demo'));
        auth()->logout();

        foreach (['demo', 'password', ''] as $guess) {
            $this->post(route('login.submit'), ['login' => 'demo', 'password' => $guess]);
            $this->assertGuest();
        }
    }
}
