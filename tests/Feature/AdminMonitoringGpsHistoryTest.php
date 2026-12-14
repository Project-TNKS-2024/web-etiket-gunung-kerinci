<?php

namespace Tests\Feature;

use App\Models\GkCheckpointLog;
use App\Models\GkPost;
use App\Models\GkTracking;
use App\Models\User;
use App\Models\gk_booking;
use App\Models\gk_pendaki;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminMonitoringGpsHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $otherAdmin;
    private User $hikerUser;
    private int $destinationId;
    private int $otherDestinationId;
    private gk_booking $activeBooking;
    private gk_booking $inactiveBooking;
    private gk_pendaki $activePendaki;
    private gk_pendaki $inactivePendaki;
    private GkPost $post;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();
        $bioId = (string) Str::uuid();
        DB::table('biodatas')->insert([
            'id' => $bioId,
            'nik' => $bioId,
            'kenegaraan' => 'ID',
            'first_name' => 'Satria',
            'last_name' => 'Uji',
            'lampiran_identitas' => 'test.jpg',
            'no_hp' => '081234567890',
            'jenis_kelamin' => 'l',
            'tanggal_lahir' => '1995-01-01',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->hikerUser = User::create([
            'email' => 'hiker-gps@example.test',
            'password' => 'password',
            'id_bio' => $bioId,
        ]);

        $this->destinationId = DB::table('destinasis')->insertGetId([
            'nama' => 'Gunung Kerinci',
            'kategori' => 'gunung',
            'lokasi' => 'Jambi',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->otherDestinationId = DB::table('destinasis')->insertGetId([
            'nama' => 'Gunung Lain',
            'kategori' => 'gunung',
            'lokasi' => 'Sumbar',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->admin = User::create([
            'email' => 'admin-kerinci@example.test',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $this->admin->destinasis()->attach($this->destinationId);

        $this->otherAdmin = User::create([
            'email' => 'admin-other@example.test',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $this->otherAdmin->destinasis()->attach($this->otherDestinationId);

        $gateId = DB::table('gk_gates')->insertGetId([
            'nama' => 'Kersik Tuo',
            'id_destinasi' => $this->destinationId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $packageId = DB::table('gk_paket_tikets')->insertGetId([
            'id_destinasi' => $this->destinationId,
            'nama' => 'Pendakian',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $ticketId = DB::table('gk_tiket_pendakis')->insertGetId([
            'id_paket_tiket' => $packageId,
            'kategori_pendaki' => 'wni',
            'harga_masuk_wk' => 0,
            'harga_masuk_wd' => 0,
            'harga_kemah' => 0,
            'harga_traking' => 0,
            'harga_ansuransi' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->activeBooking = gk_booking::create([
            'id_user' => $this->hikerUser->id,
            'id_tiket' => $ticketId,
            'tanggal_masuk' => today(),
            'tanggal_keluar' => today()->addDays(2),
            'total_hari' => 3,
            'total_pendaki_wni' => 1,
            'total_pendaki_wna' => 0,
            'gate_masuk' => $gateId,
            'gate_keluar' => $gateId,
            'status_booking' => 6,
            'total_pembayaran' => 0,
        ]);
        $this->activePendaki = gk_pendaki::create([
            'booking_id' => $this->activeBooking->id,
            'id_bio' => $bioId,
            'usia' => 30,
        ]);

        $this->inactiveBooking = gk_booking::create([
            'id_user' => $this->hikerUser->id,
            'id_tiket' => $ticketId,
            'tanggal_masuk' => today()->subDays(5),
            'tanggal_keluar' => today()->subDays(3),
            'total_hari' => 3,
            'total_pendaki_wni' => 1,
            'total_pendaki_wna' => 0,
            'gate_masuk' => $gateId,
            'gate_keluar' => $gateId,
            'status_booking' => 8,
            'total_pembayaran' => 0,
        ]);
        $this->inactivePendaki = gk_pendaki::create([
            'booking_id' => $this->inactiveBooking->id,
            'id_bio' => $bioId,
            'usia' => 30,
        ]);

        $this->post = GkPost::create([
            'nama' => 'Pos 1 Bangku Panjang',
            'urutan' => 1,
            'latitude' => -1.7340,
            'longitude' => 101.2600,
            'id_gate' => $gateId,
            'qr_code_value' => 'POS-1-GPS-TEST',
            'status' => true,
        ]);
    }

    public function test_gps_history_returns_chronological_gps_points_separate_from_checkpoints(): void
    {
        // Masukkan titik GPS tidak berurutan waktu + 1 titik masa depan (harus diabaikan) + 1 check-in (tidak boleh masuk GPS points)
        $t2 = now()->subMinutes(10);
        $t1 = now()->subMinutes(20);
        $t3 = now()->subMinutes(5);

        GkTracking::create([
            'id_pendaki' => $this->activePendaki->id,
            'id_booking' => $this->activeBooking->id,
            'latitude' => -1.7400,
            'longitude' => 101.2610,
            'altitude' => 2100,
            'accuracy' => 8,
            'battery_level' => 88,
            'recorded_at' => $t2,
        ]);
        GkTracking::create([
            'id_pendaki' => $this->activePendaki->id,
            'id_booking' => $this->activeBooking->id,
            'latitude' => -1.7350,
            'longitude' => 101.2600,
            'altitude' => 2000,
            'accuracy' => 5,
            'battery_level' => 92,
            'recorded_at' => $t1,
        ]);
        GkTracking::create([
            'id_pendaki' => $this->activePendaki->id,
            'id_booking' => $this->activeBooking->id,
            'latitude' => -1.7290,
            'longitude' => 101.2620,
            'altitude' => 2250,
            'accuracy' => 10,
            'battery_level' => 85,
            'recorded_at' => $t3,
        ]);
        GkTracking::create([
            'id_pendaki' => $this->activePendaki->id,
            'id_booking' => $this->activeBooking->id,
            'latitude' => -1.7000,
            'longitude' => 101.2650,
            'recorded_at' => now()->addHour(),
        ]);

        GkCheckpointLog::create([
            'id_pendaki' => $this->activePendaki->id,
            'id_post' => $this->post->id,
            'id_booking' => $this->activeBooking->id,
            'phase' => 'naik',
            'method' => 'qr',
            'checked_at' => now()->subMinutes(15),
        ]);

        // Cek ringkasan di /admin/monitoring menyertakan gps_point_count = 3 & gps_history_url
        $snapshot = $this->actingAs($this->admin)
            ->getJson('/admin/monitoring')
            ->assertOk()
            ->json();

        $hiker = collect($snapshot['hikers'])->firstWhere('id', $this->activePendaki->id);
        $this->assertSame(3, $hiker['gps_point_count']);
        $this->assertSame(route('admin.monitoring.gpsHistory', $this->activePendaki->id), $hiker['gps_history_url']);

        // Cek endpoint riwayat GPS mengembalikan 3 titik berurutan kronologis (t1 -> t2 -> t3)
        $response = $this->actingAs($this->admin)
            ->getJson(route('admin.monitoring.gpsHistory', $this->activePendaki->id))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $payload = $response->json();
        $this->assertSame('server_gps_tracking', $payload['source']);
        $this->assertSame(3, $payload['total_points']);
        $this->assertSame(3, $payload['returned_points']);
        $this->assertFalse($payload['truncated']);
        $this->assertCount(3, $payload['points']);
        $this->assertEqualsWithDelta(-1.7350, $payload['points'][0]['latitude'], 0.00001);
        $this->assertEqualsWithDelta(-1.7400, $payload['points'][1]['latitude'], 0.00001);
        $this->assertEqualsWithDelta(-1.7290, $payload['points'][2]['latitude'], 0.00001);
    }

    public function test_gps_history_respects_query_limit_and_returns_latest_points_in_order(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            GkTracking::create([
                'id_pendaki' => $this->activePendaki->id,
                'id_booking' => $this->activeBooking->id,
                'latitude' => -1.7400 + ($i * 0.001),
                'longitude' => 101.2600,
                'recorded_at' => now()->subMinutes(50 - ($i * 10)),
            ]);
        }

        $payload = $this->actingAs($this->admin)
            ->getJson(route('admin.monitoring.gpsHistory', $this->activePendaki->id) . '?limit=2')
            ->assertOk()
            ->json();

        $this->assertSame(4, $payload['total_points']);
        $this->assertSame(2, $payload['returned_points']);
        $this->assertTrue($payload['truncated']);
        $this->assertSame(2, $payload['limit']);
        // Harus mengembalikan titik #3 lalu #4 (terbaru, tetap urut lama -> baru)
        $this->assertEqualsWithDelta(-1.7370, $payload['points'][0]['latitude'], 0.00001);
        $this->assertEqualsWithDelta(-1.7360, $payload['points'][1]['latitude'], 0.00001);
    }

    public function test_gps_history_enforces_role_destination_and_active_booking_scope(): void
    {
        $url = route('admin.monitoring.gpsHistory', $this->activePendaki->id);

        // Guest -> redirect login
        $this->getJson($url)->assertRedirect(route('login'));

        // Pendaki non-admin -> 403
        $this->actingAs($this->hikerUser)->getJson($url)->assertForbidden();

        // Admin destinasi lain -> 404
        $this->actingAs($this->otherAdmin)->getJson($url)->assertNotFound();

        // Pendaki dari booking non-aktif (status_booking = 8) -> 404
        $this->actingAs($this->admin)
            ->getJson(route('admin.monitoring.gpsHistory', $this->inactivePendaki->id))
            ->assertNotFound();
    }
}
