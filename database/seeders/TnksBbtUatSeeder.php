<?php

namespace Database\Seeders;

use App\Models\bio_pendaki;
use App\Models\destinasi;
use App\Models\gk_booking;
use App\Models\gk_gates;
use App\Models\gk_paket_tiket;
use App\Models\gk_pendaki;
use App\Models\GkCheckpointLog;
use App\Models\GkPost;
use App\Models\statusPendaki;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Data simulasi BBT/UAT. Tidak memperbarui atau mereset data yang sudah ada. */
class TnksBbtUatSeeder extends Seeder
{
    private const MARKER = 'SIMULASI BBT UAT TNKS';

    public function run(): void
    {
        DB::transaction(function (): void {
            $destination = destinasi::where('nama', 'Gunung Kerinci')->firstOrFail();
            $gate = gk_gates::where('id_destinasi', $destination->id)->where('nama', 'Desa Kersik Tuo')->firstOrFail();
            $package = gk_paket_tiket::where('id_destinasi', $destination->id)->where('nama', 'Umum')->firstOrFail();
            $posts = GkPost::where('id_gate', $gate->id)->where('status', true)->get()->keyBy('nama');
            foreach (['Kersik Tuo', 'Pintu Rimba', 'Bangku Panjang', 'Batu Lumut'] as $name) {
                if (! isset($posts[$name])) throw new \RuntimeException("Pos aktif {$name} tidak ditemukan; tidak ada data yang dibuat.");
            }
            $today = now(config('app.timezone'))->startOfDay();
            foreach (['pemandu', 'pendaki'] as $groupIndex => $group) {
                for ($i = 1; $i <= 10; $i++) {
                    $number = sprintf('%02d', $i);
                    $key = ($group === 'pemandu' ? 'G' : 'P').$number;
                    $email = $group.$number.'@gmail.com';
                    $marker = self::MARKER.' '.$key;
                    $names = $group === 'pemandu' ? [1 => 'Bayu'] : [1 => 'Diko', 2 => 'Zahran', 3 => 'Ofel', 4 => 'Amir'];
                    $name = $names[$i] ?? ucfirst($group).' '.$number;
                    $existing = User::where('email', $email)->first();
                    if ($existing) {
                        if (! $existing->biodata || $existing->biodata->keterangan !== $marker.' KETUA') {
                            throw new \RuntimeException("Email {$email} sudah digunakan oleh akun lain; semua perubahan dibatalkan.");
                        }
                        $this->command?->warn("{$email} sudah tersedia; tidak diubah atau direset.");
                        continue;
                    }
                    $bios = [];
                    for ($j = 0; $j < 3; $j++) {
                        $bioMarker = $marker.($j === 0 ? ' KETUA' : ' ANGGOTA '.$j);
                        $nik = sprintf('9900%02d%02d%08d', $groupIndex + 1, $i, $j + 1);
                        if (bio_pendaki::where('nik', $nik)->orWhere('keterangan', $bioMarker)->exists()) {
                            throw new \RuntimeException("Biodata {$bioMarker} atau NIK simulasi sudah ada; semua perubahan dibatalkan.");
                        }
                        $bios[] = bio_pendaki::create([
                            'nik' => $nik, 'kenegaraan' => 'ID',
                            'first_name' => $j === 0 ? $name : ($j === 1 ? 'Andi' : 'Budi'),
                            'last_name' => $j === 0 ? '' : 'Simulasi '.$key,
                            'lampiran_identitas' => 'simulasi-uat.jpg', 'no_hp' => '0000000000',
                            'no_hp_darurat' => null, 'jenis_kelamin' => 'l', 'tanggal_lahir' => '2000-01-01',
                            'keterangan' => $bioMarker, 'verified' => 'verified',
                        ]);
                    }
                    $user = User::create(['email' => $email, 'password' => Hash::make('password'),
                        'role' => 'user', 'gauth_type' => 'manual', 'id_bio' => $bios[0]->id, 'email_verified_at' => now()]);
                    foreach (['aktif', 'selesai'] as $scenario) {
                        $code = 'UAT'.$key.($scenario === 'aktif' ? 'A' : 'S');
                        if (gk_booking::where('unique_code', $code)->exists()) throw new \RuntimeException("Kode {$code} sudah ada; semua perubahan dibatalkan.");
                        $start = $scenario === 'aktif' ? $today->copy()->subDay() : $today->copy()->subDays(10);
                        $end = $scenario === 'aktif' ? $today->copy()->addDays(2) : $start->copy()->addDays(2);
                        $in = $start->copy()->setTime(8, 0);
                        $out = $end->copy()->setTime(16, 0);
                        $booking = gk_booking::create([
                            'id_user' => $user->id, 'id_tiket' => $package->id,
                            'tanggal_masuk' => $start->toDateString(), 'tanggal_keluar' => $end->toDateString(),
                            'total_hari' => (int) $start->diffInDays($end) + 1, 'total_pendaki_wni' => 3,
                            'total_pendaki_wna' => 0, 'gate_masuk' => $gate->id, 'gate_keluar' => $gate->id,
                            'status_booking' => $scenario === 'aktif' ? 6 : 8, 'status_pembayaran' => true,
                            'total_pembayaran' => 0, 'unique_code' => $code, 'keterangan' => $marker.' '.strtoupper($scenario),
                        ]);
                        $members = [];
                        foreach ($bios as $bio) {
                            $members[] = gk_pendaki::create([
                                'booking_id' => $booking->id, 'id_bio' => $bio->id, 'usia' => 26, 'tagihan' => 0,
                                'tracking_phase' => $scenario === 'aktif' ? 'naik' : 'turun', 'checkin_at' => $in,
                                'actual_checkout_at' => $scenario === 'selesai' ? $out : null,
                                'checkout_recorded_at' => $scenario === 'selesai' ? $out : null,
                                'checkout_reason' => $scenario === 'selesai' ? 'Simulasi pengujian selesai' : null,
                            ]);
                        }
                        $booking->forceFill(['ketua_pendaki_id' => $members[0]->id])->save();
                        foreach ($members as $member) {
                            $this->history($member, 2, $in, 'Simulasi check-in tiket');
                            if ($scenario === 'selesai') $this->history($member, 3, $out, 'Simulasi check-out tiket');
                            $this->checkpoint($booking, $member, $posts['Kersik Tuo'], $in->copy()->addMinutes(10));
                        }
                    }
                    $this->command?->info("Dibuat: {$email} dan dua perjalanan simulasi.");
                }
            }
        });
    }

    private function history(gk_pendaki $member, int $status, $at, string $detail): void
    {
        $history = new statusPendaki(['id_pendaki' => $member->id, 'status' => $status, 'detail' => $detail]);
        $history->created_at = $at;
        $history->updated_at = $at;
        $history->save();
    }

    private function checkpoint(gk_booking $booking, gk_pendaki $member, GkPost $post, $at): void
    {
        GkCheckpointLog::create([
            'id_pendaki' => $member->id, 'id_post' => $post->id, 'id_booking' => $booking->id,
            'phase' => 'naik', 'method' => 'qr', 'latitude' => $post->latitude, 'longitude' => $post->longitude,
            'is_manual_override' => false, 'checked_at' => $at,
        ]);
    }
}
