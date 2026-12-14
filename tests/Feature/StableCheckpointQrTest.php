<?php

namespace Tests\Feature;

use App\Models\GkPost;
use Database\Seeders\TrailPostSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StableCheckpointQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_codes_are_unique_stable_on_reseed_and_independent_of_post_ids(): void
    {
        $destination = DB::table('destinasis')->insertGetId(['nama' => 'Kerinci', 'kategori' => 'gunung', 'lokasi' => 'Jambi']);
        DB::table('gk_gates')->insert([
            ['id' => 10, 'nama' => 'Desa Kersik Tuo', 'id_destinasi' => $destination],
            ['id' => 20, 'nama' => 'Solok Selatan', 'id_destinasi' => $destination],
        ]);
        $this->seed(TrailPostSeeder::class);
        $before = GkPost::orderBy('id_gate')->orderBy('nama')->get();
        $codes = $before->pluck('qr_code_value')->all();
        $this->assertCount(15, $codes);
        $this->assertCount(15, array_unique($codes));
        $ids = $before->pluck('id')->all();
        $this->seed(TrailPostSeeder::class);
        $this->assertSame($codes, GkPost::orderBy('id_gate')->orderBy('nama')->pluck('qr_code_value')->all());
        GkPost::query()->delete();
        GkPost::create(['id_gate' => 10, 'nama' => 'Dummy', 'urutan' => 100, 'latitude' => -1.7, 'longitude' => 101.2]);
        $this->seed(TrailPostSeeder::class);
        $after = GkPost::where('nama', '!=', 'Dummy')->orderBy('id_gate')->orderBy('nama')->get();
        $this->assertSame($codes, $after->pluck('qr_code_value')->all());
        $this->assertNotSame($ids, $after->pluck('id')->all());
    }
}
