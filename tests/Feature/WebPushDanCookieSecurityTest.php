<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPushDanCookieSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_pengguna_dapat_mendaftar_dan_menghapus_langganan_push_notification(): void
    {
        $wali = User::where('username', 'wali1')->first();

        $endpoint = 'https://fcm.googleapis.com/fcm/send/sample-device-token-123';

        $response = $this->actingAs($wali)->postJson('/push-subscriptions', [
            'endpoint'         => $endpoint,
            'keys'             => [
                'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7Dk',
                'auth'   => 'tBHItJI5svbpez7KI4CCXg',
            ],
            'content_encoding' => 'aes128gcm',
        ]);

        $response->assertStatus(200)->assertJson(['status' => 'subscribed']);

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id'       => $wali->id,
            'endpoint_hash' => hash('sha256', $endpoint),
        ]);

        $unsub = $this->actingAs($wali)->deleteJson('/push-subscriptions', [
            'endpoint' => $endpoint,
        ]);

        $unsub->assertStatus(200)->assertJson(['status' => 'unsubscribed']);

        $this->assertDatabaseMissing('push_subscriptions', [
            'endpoint_hash' => hash('sha256', $endpoint),
        ]);
    }

    public function test_security_headers_dan_konfigurasi_cookie_aman_aktif(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->assertTrue(config('session.http_only'));
        $this->assertTrue(config('session.encrypt'));
        $this->assertEquals('lax', config('session.same_site'));
    }

    public function test_https_mengaktifkan_hsts_dan_secure_cookie(): void
    {
        $response = $this->get('https://localhost/login');

        $response->assertStatus(200);
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->assertTrue(config('session.secure'));
    }
}
