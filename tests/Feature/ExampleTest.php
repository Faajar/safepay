<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_redirects_guest_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }

    public function test_login_and_register_pages_are_accessible(): void
    {
        $this->get('/login')->assertStatus(200)->assertSee('Masuk SafePay');
        $this->get('/register')->assertStatus(200)->assertSee('Buat Akun SafePay');
    }

    public function test_dashboard_and_explorer_require_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/explorer')->assertRedirect('/login');
    }

    public function test_user_can_register_and_is_logged_in(): void
    {
        $response = $this->post('/register', [
            'name' => 'Eka',
            'email' => 'eka@safepay.test',
            'role' => 'auditor',
            'wallet_address' => '0x15d34AAf54267DB7D7c367839AAf71A00a2C6A65',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $user = User::where('email', 'eka@safepay.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('auditor', $user->role);
        $this->assertSame('0x15d34aaf54267db7d7c367839aaf71a00a2c6a65', $user->address());
    }

    public function test_public_registration_cannot_assign_validator_role(): void
    {
        $response = $this->post('/register', [
            'name' => 'Hacker',
            'email' => 'hacker@safepay.test',
            'role' => 'validator',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertSessionHasErrors('role');
        $this->assertGuest();
    }

    public function test_authenticated_user_can_disconnect_wallet(): void
    {
        $user = User::create([
            'name' => 'Andi',
            'email' => 'andi@safepay.test',
            'password' => 'password',
            'role' => 'buyer',
        ]);
        $user->wallet()->create(['wallet_address' => '0xf39fd6e51aad88f6f4ce6ab8827279cfffb92266']);

        $response = $this->actingAs($user)->post('/wallet/disconnect');

        $response->assertRedirect('/dashboard');
        $this->assertNull($user->fresh()->address());
    }

    public function test_full_dummy_wallet_escrow_flow_and_explorer_verify(): void
    {
        config(['safepay.mode' => 'dummy']);
        $this->seed(\Database\Seeders\DemoSeeder::class);

        $andi = User::where('email', 'andi@safepay.test')->firstOrFail();
        $budi = User::where('email', 'budi@safepay.test')->firstOrFail();
        $dinda = User::where('email', 'dinda@safepay.test')->firstOrFail();

        // 1. Andi creates order 200 USDT
        $this->actingAs($andi)->post('/orders', [
            'seller_id' => $budi->id,
            'product_name' => 'Sepatu Demo',
            'amount' => 200,
        ])->assertRedirect('/dashboard');

        $order = \App\Models\Order::latest('id')->firstOrFail();

        // 2. Andi pays via dummy wallet
        $this->actingAs($andi)->post("/orders/{$order->id}/manual", [
            'action' => 'pay',
        ])->assertRedirect('/dashboard');

        $this->assertSame(999_800, (int) $andi->wallet()->first()->balance);
        $this->assertSame('FUNDED', $order->fresh()->escrow->status);

        // 3. Budi ships
        $this->actingAs($budi)->post("/orders/{$order->id}/manual", [
            'action' => 'ship',
        ])->assertRedirect('/dashboard');

        $this->assertSame('SHIPPED', $order->fresh()->escrow->status);

        // 4. Andi confirms received
        $this->actingAs($andi)->post("/orders/{$order->id}/manual", [
            'action' => 'confirm',
        ])->assertRedirect('/dashboard');

        $this->assertSame('RELEASED', $order->fresh()->escrow->status);
        $this->assertSame(1_000_200, (int) $budi->wallet()->first()->balance);

        // 5. Dinda verifies tx hash in Explorer
        $tx = \App\Models\BlockchainTransaction::latest('id')->firstOrFail();
        $this->actingAs($dinda)->get("/explorer/{$tx->tx_hash}")
            ->assertStatus(200)
            ->assertSee('TERVERIFIKASI DI BLOCKCHAIN');

        // 6. Top-up dummy USDT
        $this->actingAs($andi)->post('/wallet/topup')->assertRedirect();
        $this->assertSame(1_000_800, (int) $andi->wallet()->first()->balance);
    }
}
