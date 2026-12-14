<?php

namespace Tests\Feature;

use App\Models\GkCheckpointLog;
use App\Models\GkCheckpointMemberNote;
use App\Models\GkPost;
use App\Models\User;
use App\Models\gk_booking;
use App\Models\gk_pendaki;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminBookingCheckpointAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $otherAdmin;
    private gk_booking $booking;
    private gk_pendaki $leaderHiker;
    private gk_pendaki $memberHiker;
    private GkPost $pos1;
    private GkPost $pos2;
    private GkPost $summit;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Asia/Jakarta']);
        date_default_timezone_set('Asia/Jakarta');

        $now = now();
        $viewBooking = Permission::firstOrCreate(['name' => 'view-booking', 'guard_name' => 'web']);

        $this->admin = User::create([
            'email' => 'admin-attendance@example.test',
            'password' => 'password',
            'role' => 'admin',
            'email_verified_at' => $now,
        ]);
        $this->admin->givePermissionTo($viewBooking);

        $this->otherAdmin = User::create([
            'email' => 'admin-other@example.test',
            'password' => 'password',
            'role' => 'admin',
            'email_verified_at' => $now,
        ]);
        $this->otherAdmin->givePermissionTo($viewBooking);

        $bioIds = [];
        foreach (['Ketua Regu', 'Anggota Satu'] as $name) {
            $id = (string) Str::uuid();
            $bioIds[$name] = $id;
            DB::table('biodatas')->insert([
                'id' => $id,
                'nik' => $id,
                'kenegaraan' => 'ID',
                'first_name' => $name,
                'lampiran_identitas' => 'test.jpg',
                'no_hp' => '081234567890',
                'jenis_kelamin' => 'l',
                'tanggal_lahir' => '1995-01-01',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $leaderUser = User::create([
            'email' => 'ketua-attendance@example.test',
            'password' => 'password',
            'id_bio' => $bioIds['Ketua Regu'],
            'email_verified_at' => $now,
        ]);

        $destId = DB::table('destinasis')->insertGetId([
            'nama' => 'Gunung Kerinci',
            'kategori' => 'gunung',
            'lokasi' => 'Jambi',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->admin->destinasis()->attach($destId);

        $gateId = DB::table('gk_gates')->insertGetId([
            'nama' => 'Kersik Tuo',
            'id_destinasi' => $destId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $pkgId = DB::table('gk_paket_tikets')->insertGetId([
            'id_destinasi' => $destId,
            'nama' => 'Pendakian Kerinci',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('gk_tiket_pendakis')->insert([
            'id_paket_tiket' => $pkgId,
            'kategori_pendaki' => 'wni',
            'harga_masuk_wk' => 50000,
            'harga_masuk_wd' => 40000,
            'harga_kemah' => 0,
            'harga_traking' => 0,
            'harga_ansuransi' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->booking = gk_booking::create([
            'id_user' => $leaderUser->id,
            'id_tiket' => $pkgId,
            'tanggal_masuk' => today()->toDateString(),
            'tanggal_keluar' => today()->addDays(2)->toDateString(),
            'total_hari' => 3,
            'total_pendaki_wni' => 2,
            'total_pendaki_wna' => 0,
            'gate_masuk' => $gateId,
            'gate_keluar' => $gateId,
            'status_booking' => 6,
            'total_pembayaran' => 0,
            'unique_code' => 'KRNCTEST01',
        ]);

        $this->leaderHiker = gk_pendaki::create([
            'booking_id' => $this->booking->id,
            'id_bio' => $bioIds['Ketua Regu'],
            'usia' => 30,
        ]);

        $this->memberHiker = gk_pendaki::create([
            'booking_id' => $this->booking->id,
            'id_bio' => $bioIds['Anggota Satu'],
            'usia' => 28,
        ]);

        $this->pos1 = GkPost::create([
            'nama' => 'Pos 1 Pintu Rimba',
            'urutan' => 1,
            'latitude' => -1.704,
            'longitude' => 101.266,
            'id_gate' => $gateId,
            'qr_code_value' => 'POS-1',
            'status' => true,
            'is_summit' => false,
        ]);
        $this->pos2 = GkPost::create([
            'nama' => 'Pos 2 Bangku Panjang',
            'urutan' => 2,
            'latitude' => -1.700,
            'longitude' => 101.264,
            'id_gate' => $gateId,
            'qr_code_value' => 'POS-2',
            'status' => true,
            'is_summit' => false,
        ]);
        $this->summit = GkPost::create([
            'nama' => 'Puncak Indrapura',
            'urutan' => 3,
            'latitude' => -1.697,
            'longitude' => 101.264,
            'id_gate' => $gateId,
            'qr_code_value' => 'PUNCAK',
            'status' => true,
            'is_summit' => true,
        ]);
    }

    public function test_show_booking_renders_full_attendance_matrix_for_all_members_posts_and_phases(): void
    {
        GkCheckpointLog::create([
            'id_pendaki' => $this->leaderHiker->id,
            'id_post' => $this->pos1->id,
            'id_booking' => $this->booking->id,
            'phase' => 'naik',
            'method' => 'qr',
            'checked_at' => Carbon::parse('2026-12-09 08:15:00', 'Asia/Jakarta'),
        ]);

        GkCheckpointLog::create([
            'id_pendaki' => $this->memberHiker->id,
            'id_post' => $this->pos1->id,
            'id_booking' => $this->booking->id,
            'phase' => 'naik',
            'method' => 'manual',
            'is_manual_override' => true,
            'checked_at' => Carbon::parse('2026-12-09 08:20:00', 'Asia/Jakarta'),
        ]);

        GkCheckpointMemberNote::create([
            'id_booking' => $this->booking->id,
            'id_pendaki' => $this->memberHiker->id,
            'id_post' => $this->pos2->id,
            'phase' => 'naik',
            'note' => 'Kram ringan, istirahat sebentar',
            'updated_by' => $this->booking->id_user,
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.destinasi.booking.show', ['id' => $this->booking->id]));

        $response->assertOk();
        $response->assertSee('Riwayat Kehadiran Per Pos');
        // 3 pos naik + 2 pos turun (puncak tidak diulang) = 5 slot x 2 pendaki = 10 baris; 2 tercatat.
        $response->assertSee('2/10 tercatat');
        $response->assertSee('Menampilkan 10 dari 10 baris');
        $response->assertSee('Belum tercatat');
        $response->assertSee('tidak otomatis berarti pendaki tidak hadir');
        $response->assertSee('belum tersinkron');
        $response->assertSee('09/12/2026 08:15 WIB');
        $response->assertSee('09/12/2026 08:20 WIB');
        $response->assertSee('QR');
        $response->assertSee('Manual');
        $response->assertSee('Override');
        $response->assertSee('Kram ringan, istirahat sebentar');
        $response->assertSee('filterAttendancePost');
        $response->assertSee('filterAttendancePhase');
        $response->assertSee('filterAttendancePendaki');
        $response->assertSee('filterAttendanceStatus');

        $attendance = $response->viewData('checkpointAttendance');
        $this->assertSame(10, $attendance['total_slots']);
        $this->assertSame(2, $attendance['recorded_count']);
        $summitTurun = collect($attendance['rows'])->first(
            fn (array $r) => $r['post_id'] === $this->summit->id && $r['phase'] === 'turun'
        );
        $this->assertNull($summitTurun);
    }

    public function test_admin_without_destination_access_is_forbidden(): void
    {
        $this->actingAs($this->otherAdmin)
            ->get(route('admin.destinasi.booking.show', ['id' => $this->booking->id]))
            ->assertForbidden();
    }
}
