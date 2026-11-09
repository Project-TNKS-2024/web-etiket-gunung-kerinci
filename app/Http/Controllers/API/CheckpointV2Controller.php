<?php

namespace App\Http\Controllers\API;

use App\Exceptions\CheckpointException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\helper\ApiResponse;
use App\Models\gk_booking;
use App\Models\gk_pendaki;
use App\Models\GkCheckpointLog;
use App\Models\GkCheckpointMemberNote;
use App\Models\GkPost;
use App\Services\CheckpointItineraryService;
use App\Services\CheckpointVisitService;
use App\Services\GeoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kontrak v2 untuk checkpoint naik–turun. Endpoint v1 tetap menyajikan proyeksi
 * naik dengan makna lama; kontrak ini menambah fase dan idempotensi event.
 */
class CheckpointV2Controller extends Controller
{
    public function __construct(
        private CheckpointVisitService $visits,
        private CheckpointItineraryService $itinerary
    ) {}

    /**
     * GET /api/tracking/v2/posts/{gate_id}
     */
    public function posts($gateId)
    {
        $posts = GkPost::where('id_gate', $gateId)
            ->where('status', true)
            ->with(['gate:id,id_destinasi', 'gate.destinasi:id,status_gunung'])
            ->orderBy('urutan')
            ->get([
                'id', 'id_gate', 'nama', 'urutan', 'latitude', 'longitude', 'altitude', 'radius_meter', 'detail',
                'is_summit', 'mountain_status', 'water_source_status', 'camping_status', 'temperature_c',
                'distance_to_next_m', 'estimated_time_minutes', 'estimated_descent_time_minutes',
                'distance_to_summit_m', 'info_note', 'info_updated_at', 'map_image_path',
            ]);

        // Kondisi gunung satu destinasi: sumbernya status destinasi, bukan data per pos.
        $posts->each(function (GkPost $post): void {
            $post->mountain_status = $post->gate?->destinasi?->statusGunungLabel();
            $post->makeHidden('id_gate');
        });

        return ApiResponse::success($posts);
    }

    /**
     * POST /api/tracking/v2/checkpoint/qr
     */
    public function scanQr(Request $request)
    {
        $validated = $request->validate([
            'qr_code_value' => 'required|string',
            'pendaki_id' => 'sometimes|nullable|uuid',
            'phase' => 'required|in:naik,turun',
            'id_client_event' => 'required|uuid',
            'recorded_at' => 'required|date',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'altitude' => 'nullable|numeric|between:-99999.99,99999.99',
            'accuracy' => 'nullable|numeric|between:0,9999.99',
            'battery_level' => 'nullable|integer|between:0,100',
            'position_recorded_at' => 'nullable|date|before_or_equal:'.now()->addMinutes(5)->toIso8601String(),
        ]);

        [$actor, $target, $error] = $this->resolveTarget($request->user(), $validated['pendaki_id'] ?? null);
        if ($error !== null) {
            return $error;
        }

        $post = GkPost::where('qr_code_value', $validated['qr_code_value'])
            ->where('status', true)->first();
        if (! $post || (int) $post->id_gate !== (int) $actor->booking->gate_masuk) {
            return ApiResponse::error('QR code tidak valid', null, 404);
        }

        try {
            $recordedAt = Carbon::parse($validated['recorded_at']);
            $result = $this->visits->record(
                $actor, $target, $post, $validated['phase'], 'qr',
                $validated['latitude'] ?? null, $validated['longitude'] ?? null,
                false, $validated['id_client_event'], $recordedAt, $validated
            );
            $data = $this->visits->checkinResponse($result['log'], $result['target'], $post, $result['idempotent']);

            return ApiResponse::success($data, "Check-in berhasil di {$post->nama}", $result['idempotent'] ? 200 : 201);
        } catch (CheckpointException $e) {
            return ApiResponse::error($e->getMessage(), $e->toErrors(), $e->httpStatus);
        }
    }

    /**
     * POST /api/tracking/v2/checkpoint/manual
     */
    public function manualCheckin(Request $request)
    {
        $validated = $request->validate([
            'post_id' => 'required|exists:gk_posts,id',
            'pendaki_id' => 'sometimes|nullable|uuid',
            'phase' => 'required|in:naik,turun',
            'id_client_event' => 'required|uuid',
            'recorded_at' => 'required|date',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'altitude' => 'nullable|numeric|between:-99999.99,99999.99',
            'accuracy' => 'nullable|numeric|between:0,9999.99',
            'battery_level' => 'nullable|integer|between:0,100',
            'position_recorded_at' => 'nullable|date|before_or_equal:'.now()->addMinutes(5)->toIso8601String(),
        ]);

        [$actor, $target, $error] = $this->resolveTarget($request->user(), $validated['pendaki_id'] ?? null);
        if ($error !== null) {
            return $error;
        }

        $post = GkPost::findOrFail($validated['post_id']);
        if ((int) $post->id_gate !== (int) $actor->booking->gate_masuk) {
            return ApiResponse::error('Pos tidak ditemukan', null, 404);
        }

        $distance = GeoService::distance(
            (float) $validated['latitude'], (float) $validated['longitude'],
            (float) $post->latitude, (float) $post->longitude
        );

        try {
            $recordedAt = Carbon::parse($validated['recorded_at']);
            $result = $this->visits->record(
                $actor, $target, $post, $validated['phase'], 'manual',
                (float) $validated['latitude'], (float) $validated['longitude'],
                false, $validated['id_client_event'], $recordedAt, $validated
            );
            $data = $this->visits->checkinResponse($result['log'], $result['target'], $post, $result['idempotent']);
            $data['is_manual_override'] = false;
            $data['distance_from_post'] = round($distance, 2);

            return ApiResponse::success($data, "Check-in manual berhasil di {$post->nama}", $result['idempotent'] ? 200 : 201);
        } catch (CheckpointException $e) {
            return ApiResponse::error($e->getMessage(), $e->toErrors(), $e->httpStatus);
        }
    }

    /** Catatan terpisah dari log check-in: tidak mengubah kehadiran/progres. */
    public function saveMemberNote(Request $request)
    {
        $data = $request->validate([
            'id_pendaki' => 'required|uuid',
            'id_post' => 'required|integer|exists:gk_posts,id',
            'phase' => 'required|in:naik,turun',
            'note' => 'present|nullable|string|max:500',
        ]);
        [$actor, $target, $error] = $this->resolveTarget($request->user(), $data['id_pendaki']);
        if ($error !== null) {
            return $error;
        }
        $post = GkPost::whereKey($data['id_post'])->where('status', true)->firstOrFail();
        if ((int) $post->id_gate !== (int) $actor->booking->gate_masuk) {
            return ApiResponse::error('Pos tidak berada di jalur booking ini.', null, 404);
        }

        return DB::transaction(function () use ($request, $actor, $target, $post, $data) {
            // Lock yang sama dengan pencatatan check-in agar catatan tidak ditulis setelah hijau.
            $locked = gk_pendaki::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->booking->status_booking !== 6) {
                return ApiResponse::error('Pendakian tidak aktif.', null, 409);
            }
            $atPost = fn ($id) => GkCheckpointLog::where('id_booking', $locked->booking_id)
                ->where('id_pendaki', $id)->where('id_post', $post->id)->where('phase', $data['phase'])->exists();
            if ($atPost($locked->id)) {
                return ApiResponse::error('Catatan hanya dapat diubah sebelum anggota check-in.', null, 409);
            }
            if ($actor->id !== $locked->id && ! $atPost($actor->id)) {
                return ApiResponse::error('Ketua harus check-in pada pos dan fase yang sama.', null, 403);
            }
            $note = GkCheckpointMemberNote::updateOrCreate([
                'id_booking' => $locked->booking_id, 'id_pendaki' => $locked->id,
                'id_post' => $post->id, 'phase' => $data['phase'],
            ], ['note' => trim($data['note'] ?? ''), 'updated_by' => $request->user()->id]);

            return ApiResponse::success($note->only([
                'id_booking', 'id_pendaki', 'id_post', 'phase', 'note', 'updated_at',
            ]), 'Catatan tersimpan.');
        });
    }

    /**
     * GET /api/tracking/v2/progress/{booking_id}
     */
    public function progress(Request $request, $bookingId)
    {
        $user = $request->user();
        $booking = gk_booking::where('id', $bookingId)
            ->where(function ($query) use ($user) {
                $query->where('id_user', $user->id);
                if ($user->id_bio) {
                    $query->orWhereHas('pendakis', fn ($pendaki) => $pendaki->where('id_bio', $user->id_bio));
                }
            })
            ->firstOrFail();

        try {
            $posts = $this->itinerary->route((int) $booking->gate_masuk);
        } catch (CheckpointException $e) {
            return ApiResponse::error($e->getMessage(), $e->toErrors(), $e->httpStatus);
        }

        $booking->load('pendakis.biodata');
        $pendakiIds = $booking->pendakis->pluck('id');
        $logs = GkCheckpointLog::where('id_booking', $bookingId)
            ->whereIn('id_pendaki', $pendakiIds)
            ->get()
            ->groupBy('id_pendaki');

        $leaderBioId = $booking->ketuaPendaki()?->id_bio;
        // Urutan deterministik: ketua lebih dulu, sisanya mengikuti urutan created_at.
        $pendakis = $booking->pendakis
            ->sortBy(fn ($p) => $leaderBioId !== null && $p->id_bio === $leaderBioId ? 0 : 1)
            ->values();
        $hikers = [];
        foreach ($pendakis as $pendaki) {
            $hikers[] = $this->itinerary->forPendaki(
                $pendaki->id,
                $pendaki->fullName,
                $leaderBioId !== null && $pendaki->id_bio === $leaderBioId,
                $posts,
                $logs->get($pendaki->id, collect()),
                $pendaki->tracking_phase ?: 'naik'
            );
        }

        $leaderHiker = $user->id_bio ? $booking->pendakis->firstWhere('id_bio', $user->id_bio) : null;

        return ApiResponse::success([
            'booking_id' => $bookingId,
            'gate' => $booking->gateMasuk?->nama,
            'total_posts' => $posts->count(),
            'total_visits' => 2 * $posts->count() - 1,
            'hikers' => $hikers,
            'member_notes' => GkCheckpointMemberNote::where('id_booking', $bookingId)
                ->get(['id_booking', 'id_pendaki', 'id_post', 'phase', 'note', 'updated_at']),
            'current_pendaki_id' => $leaderHiker?->id,
        ]);
    }

    /**
     * DELETE /api/tracking/v2/checkpoint/{checkpoint_log_id}
     */
    public function cancelCheckin(Request $request, $checkpointLogId)
    {
        if (! ctype_digit((string) $checkpointLogId) || (int) $checkpointLogId < 1) {
            return ApiResponse::error('Check-in tidak ditemukan', null, 404);
        }

        $log = GkCheckpointLog::whereKey($checkpointLogId)
            ->whereHas('booking', fn ($q) => $q->where('status_booking', 6))
            ->first();
        if (! $log) {
            return ApiResponse::error('Check-in tidak ditemukan', null, 404);
        }

        [$actor, $target, $error] = $this->resolveTarget($request->user(), $log->id_pendaki);
        if ($error !== null) {
            return $error;
        }

        try {
            $result = $this->visits->cancel($log, $target);
            $data = $this->visits->cancelResponse($result['logId'], $result['target'], $result['post']);

            return ApiResponse::success($data, "Check-in dibatalkan di {$result['post']->nama}");
        } catch (CheckpointException $e) {
            return ApiResponse::error($e->getMessage(), $e->toErrors(), $e->httpStatus);
        }
    }

    /**
     * Resolve aktor (pendaki login) dan target (anggota yang diwakili, bila ada).
     *
     * @return array{0: gk_pendaki, 1: ?gk_pendaki, 2: ?JsonResponse}
     */
    private function resolveTarget($user, ?string $targetId): array
    {
        $requested = $targetId !== null
            ? gk_pendaki::whereKey($targetId)->whereHas('booking', fn ($q) => $q->where('status_booking', 6))->first()
            : null;
        if ($targetId !== null && $requested === null) {
            return [null, null, ApiResponse::error('Pendaki tidak berada pada pendakian aktif', null, 403)];
        }
        // An explicit target determines the booking; never silently choose another active hike.
        $actor = $this->getActivePendaki($user, $requested?->booking_id);
        if (! $actor) {
            return [$actor, null, ApiResponse::error('Tidak ada pendakian aktif', null, 403)];
        }

        $target = $actor;
        if ($targetId !== null && $targetId !== $actor->id) {
            if (!$actor->booking->isKetua($user)) {
                return [$actor, null, ApiResponse::error('Hanya ketua tim yang dapat mewakili anggota', null, 403)];
            }
            $target = $actor->booking->pendakis()->whereKey($targetId)->first();
            if (! $target) {
                return [$actor, null, ApiResponse::error('Pendaki bukan anggota booking aktif', null, 403)];
            }
        }

        return [$actor, $target, null];
    }

    private function getActivePendaki($user, ?string $bookingId = null): ?gk_pendaki
    {
        if (! $user->id_bio) {
            return null;
        }

        return gk_pendaki::where('id_bio', $user->id_bio)
            ->when($bookingId !== null, fn ($query) => $query->where('booking_id', $bookingId))
            ->whereHas('booking', fn ($query) => $query->where('status_booking', 6))
            ->with('booking')
            ->first();
    }
}
