<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * توكن الهاتف ينتهي، فلا يصل أي جزء رفع إلى الخادم (401).
 * الصلاحية تُثبَّت هنا عند سنة: أطول من أن تُعلِّق الاستخدام اليومي،
 * وأقصر من أن تجعل توكناً مسرّباً مفتوحاً للأبد.
 */
class MobileAuthTokenLifetimeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        $this->createSchema();
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->nullable();
            $table->string('device_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    private function login(): \Illuminate\Testing\TestResponse
    {
        DB::table('users')->insert([
            'name' => 'هاتف الاختبار',
            'email' => 'mobile-life@test.local',
            'password' => Hash::make('secret-password'),
            'role' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->postJson('/api/mobile/v4/login', [
            'username' => 'mobile-life@test.local',
            'password' => 'secret-password',
        ]);
    }

    public function test_login_issues_a_token_that_lives_a_year(): void
    {
        $this->login()->assertStatus(200)->assertJsonPath('success', true);

        $expiresAt = DB::table('personal_access_tokens')->value('expires_at');
        $this->assertNotNull($expiresAt, 'expected an expiring mobile token, got NULL');

        $days = now()->diffInDays(\Illuminate\Support\Carbon::parse($expiresAt), false);
        $this->assertGreaterThanOrEqual(364, $days, "token expires in {$days} days, expected ~365");
        $this->assertLessThanOrEqual(366, $days, "token expires in {$days} days, expected ~365");
    }

    public function test_login_response_expiry_agrees_with_the_stored_token(): void
    {
        $res = $this->login()->assertStatus(200);

        $stored = \Illuminate\Support\Carbon::parse(DB::table('personal_access_tokens')->value('expires_at'));
        $reported = \Illuminate\Support\Carbon::parse($res->json('expires_at'));

        $this->assertLessThan(60, abs($stored->diffInSeconds($reported)),
            'the expires_at sent to the phone must be the real token expiry');
    }

    public function test_wrong_password_creates_no_token(): void
    {
        DB::table('users')->insert([
            'name' => 'هاتف الاختبار',
            'email' => 'mobile-life@test.local',
            'password' => Hash::make('secret-password'),
            'role' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/mobile/v4/login', [
            'username' => 'mobile-life@test.local',
            'password' => 'wrong-password',
        ])->assertStatus(401);

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }
}
