<?php

namespace App\Console\Commands;

use App\Models\GkPost;
use App\Models\gk_gates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpdateCheckpointQr extends Command
{
    protected $signature = 'checkpoint:update-qr {--apply : Simpan perubahan setelah memeriksa daftar}';
    protected $description = 'Periksa dan perbarui QR pos yang sudah ada tanpa menghapus data';

    public function handle(): int
    {
        $routes = [
            ['gates' => ['Desa Kersik Tuo', 'Kersik Tuo', 'Desa Kresik Tuo', 'Kresik Tuo'], 'prefix' => 'KERSIK', 'posts' => [
                'Kersik Tuo' => ['KERSIK-TUO'], 'Pintu Rimba' => ['PINTU-RIMBA'], 'Bangku Panjang' => ['BANGKU-PANJANG', 'Pos 1', 'Bangku Panjang (Pos 1)'],
                'Batu Lumut' => ['BATU-LUMUT', 'Pos 2', 'Batu Lumut (Pos 2)'], 'Pondok Panorama' => ['PONDOK-PANORAMA', 'Pos 3 (Shelter 2)', 'Pondok Panorama (Pos 3)'],
                'Shelter 1' => ['SHELTER-1'], 'Shelter 2' => ['SHELTER-2'], 'Shelter 3' => ['SHELTER-3'], 'Batu Gantung' => ['BATU-GANTUNG'], 'Tugu Yudha' => ['TUGU-YUDHA'], 'Puncak Kerinci' => ['PUNCAK-KERINCI', 'Puncak Gunung Kerinci'],
            ]],
            ['gates' => ['Solok Selatan'], 'prefix' => 'SOLOK', 'posts' => [
                'Pos 1 Solok' => ['POS-1'], 'Pos 2 Solok' => ['POS-2'], 'Pos 3 Solok' => ['POS-3'], 'Puncak Kerinci' => ['PUNCAK-KERINCI'],
            ]],
        ];
        try {
            DB::transaction(function () use ($routes) {
                $changes = [];
                foreach ($routes as $route) {
                    $gates = gk_gates::whereIn('nama', $route['gates'])->lockForUpdate()->get();
                    if ($gates->count() !== 1) throw new \RuntimeException('Gate tidak unik atau tidak ditemukan: '.implode(', ', $route['gates']));
                    foreach ($route['posts'] as $name => $aliases) {
                        $suffix = array_shift($aliases);
                        $matches = GkPost::where('id_gate', $gates[0]->id)->whereIn('nama', array_merge([$name], $aliases))->lockForUpdate()->get();
                        if ($matches->count() !== 1) throw new \RuntimeException("Pos tidak unik atau tidak ditemukan: {$name}");
                        $post = $matches[0];
                        $code = 'TNKS_CHECKPOINT:'.$route['prefix'].'-'.$suffix;
                        $conflict = GkPost::where('qr_code_value', $code)->where('id', '!=', $post->id)->exists();
                        if ($conflict) throw new \RuntimeException("QR sudah dipakai pos lain: {$code}");
                        $changes[] = [$post, $code];
                        $this->line("{$post->id} | {$post->nama} | ".($post->qr_code_value ?? '(kosong)')." => {$code}");
                    }
                }
                if ($this->option('apply')) foreach ($changes as [$post, $code]) $post->update(['qr_code_value' => $code]);
            });
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info($this->option('apply') ? 'QR diperbarui.' : 'Pratinjau saja; gunakan --apply untuk menyimpan.');
        return self::SUCCESS;
    }
}
