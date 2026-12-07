<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\PoolChangeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MinerOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_POOL = 'stratum+ssl://eu.pool.example.com:443';

    public function test_user_cannot_change_another_users_miner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => 'stratum+tcp://pool.example.com:3333']);

        $this->actingAs($attacker)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://evil.example.com:3333'])
            ->assertForbidden();

        $this->assertSame('stratum+tcp://pool.example.com:3333', $miner->fresh()->pool_url);
        $this->assertSame(0, PoolChangeLog::count());
    }

    public function test_user_cannot_view_another_users_miner(): void
    {
        $miner = Miner::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('miners.show', $miner))
            ->assertForbidden();
    }

    public function test_miner_list_only_shows_own_miners(): void
    {
        $me = User::factory()->create();
        Miner::factory()->for($me)->create(['name' => 'MY-RIG']);
        Miner::factory()->create(['name' => 'NOT-MINE']);

        $this->actingAs($me)->get(route('miners.index'))
            ->assertOk()
            ->assertSee('MY-RIG')
            ->assertDontSee('NOT-MINE');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $miner = Miner::factory()->create();

        $this->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL])
            ->assertRedirect(route('login'));
    }

    public function test_owner_can_change_pool_and_change_is_audited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => 'stratum+tcp://pool.example.com:3333']);

        $this->actingAs($owner)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL])
            ->assertRedirect(route('miners.show', $miner))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::NEW_POOL, $miner->fresh()->pool_url);

        $log = PoolChangeLog::sole();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame($miner->id, $log->miner_id);
        $this->assertSame('stratum+tcp://pool.example.com:3333', $log->old_pool_url);
        $this->assertSame(self::NEW_POOL, $log->new_pool_url);
        $this->assertSame('203.0.113.7', $log->ip_address);
        $this->assertNotNull($log->created_at);
    }

    public function test_adding_a_miner_sets_owner_from_session_not_from_input(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->post(route('miners.store'), [
            'name' => 'S19-001',
            'ip_address' => '192.168.1.50',
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker_name' => 'rig01',
            'user_id' => $other->id, // mass-assignment attempt
        ])->assertRedirect(route('miners.index'));

        $this->assertSame($me->id, Miner::sole()->user_id);
        $this->assertSame(1, PoolChangeLog::count());
    }

    public static function invalidPoolUrls(): array
    {
        return [
            'http scheme' => ['http://pool.example.com:3333'],
            'plain stratum' => ['stratum://pool.example.com:3333'],
            'no port' => ['stratum+tcp://pool.example.com'],
            'port out of range' => ['stratum+tcp://pool.example.com:70000'],
            'with credentials' => ['stratum+tcp://user:pass@pool.example.com:3333'],
            'with path' => ['stratum+tcp://pool.example.com:3333/../x'],
            'bad ip' => ['stratum+tcp://999.1.1.1:3333'],
            'javascript' => ['javascript:alert(1)'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidPoolUrls')]
    public function test_invalid_pool_url_is_rejected(string $url): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();
        $before = $miner->pool_url;

        $this->actingAs($owner)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => $url])
            ->assertSessionHasErrors('pool_url');

        $this->assertSame($before, $miner->fresh()->pool_url);
        $this->assertSame(0, PoolChangeLog::count());
    }

    public function test_pool_update_endpoint_is_rate_limited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($owner)
                ->patch(route('miners.pool.update', $miner), ['pool_url' => "stratum+tcp://pool.example.com:{$i}000"])
                ->assertRedirect();
        }

        $this->actingAs($owner)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://pool.example.com:3333'])
            ->assertStatus(429);
    }

    public function test_audit_log_rows_cannot_be_edited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();
        $this->actingAs($owner)->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL]);

        $log = PoolChangeLog::sole();
        $log->new_pool_url = 'stratum+tcp://rewritten.example.com:1';
        $this->assertFalse($log->save());
        $this->assertSame(self::NEW_POOL, $log->fresh()->new_pool_url);
    }
}
