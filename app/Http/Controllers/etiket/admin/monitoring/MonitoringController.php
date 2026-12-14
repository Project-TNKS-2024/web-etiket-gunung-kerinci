<?php

namespace App\Http\Controllers\etiket\admin\monitoring;

use App\Http\Controllers\Controller;
use App\Models\GkTracking;
use App\Models\GkSos;
use App\Models\GkCheckpointLog;
use App\Models\GkCheckpointMemberNote;
use App\Models\GkEmergencyMessage;
use App\Models\gk_booking;
use App\Models\gk_pendaki;
use App\Models\GkPost;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    private const GPS_HISTORY_DEFAULT_LIMIT = 200;
    private const GPS_HISTORY_MAX_LIMIT = 500;
    /**
     * Live monitoring dashboard.
     * GET /admin/monitoring
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $destinasiIds = $user->destinasis()->pluck('destinasis.id');

        // Active hikers (status_booking = 6) at admin's destinasis
        $activeBookings = gk_booking::where('status_booking', 6)
            ->whereHas('gktiket', fn($q) => $q->whereIn('id_destinasi', $destinasiIds))
            ->with(['pendakis.biodata', 'gateMasuk', 'destinasi'])
            ->get();

        // Get last known position for each active pendaki
        $activeBookingIds = $activeBookings->pluck('id');
        $pendakiIds = $activeBookings->flatMap(fn($b) => $b->pendakis->pluck('id'));
        $canViewBooking = $user->can('view-booking');
        $lastPositions = GkTracking::whereIn('id_pendaki', $pendakiIds)
            ->select('id_pendaki', 'latitude', 'longitude', 'altitude', 'battery_level', 'recorded_at')
            ->where('id', function ($q) {
                $q->select('latest.id')
                    ->from('gk_tracking as latest')
                    ->whereColumn('latest.id_pendaki', 'gk_tracking.id_pendaki')
                    ->where('latest.recorded_at', '<=', now())
                    ->orderByDesc('latest.recorded_at')
                    ->orderByDesc('latest.id')
                    ->limit(1);
            })
            ->get()
            ->keyBy('id_pendaki');

        // Count recorded GPS points on server per active pendaki (separate from checkpoints)
        $gpsPointCounts = GkTracking::whereIn('id_pendaki', $pendakiIds)
            ->whereIn('id_booking', $activeBookingIds)
            ->where('recorded_at', '<=', now())
            ->selectRaw('id_pendaki, COUNT(*) as total')
            ->groupBy('id_pendaki')
            ->pluck('total', 'id_pendaki');

        // Last checkpoint recorded on server per active pendaki (separate from GPS location)
        $lastCheckpoints = GkCheckpointLog::whereIn('id_booking', $activeBookingIds)
            ->whereIn('id_pendaki', $pendakiIds)
            ->with('post:id,nama')
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->get()
            ->unique(fn ($log) => $log->id_booking . ':' . $log->id_pendaki)
            ->keyBy(fn ($log) => $log->id_booking . ':' . $log->id_pendaki);

        // Active SOS
        $activeSos = GkSos::whereIn('id_destinasi', $destinasiIds)
            ->whereIn('status', ['active', 'acknowledged', 'dispatched'])
            ->with('pendaki.biodata')
            ->get();

        // Active emergencies
        $activeEmergencies = GkEmergencyMessage::whereIn('id_destinasi', $destinasiIds)
            ->where('status', 'active')
            ->count();

        // Posts for map
        $posts = GkPost::whereHas('gate', fn($q) => $q->whereIn('id_destinasi', $destinasiIds))
            ->where('status', true)
            ->get();

        // Member notes per active pendaki (non-empty)
        $memberNotesByPendaki = GkCheckpointMemberNote::whereIn('id_pendaki', $pendakiIds)
            ->where('note', '!=', '')
            ->with('post')
            ->orderByDesc('updated_at')
            ->get()
            ->groupBy('id_pendaki');

        $snapshot = [
            'server_time' => now()->toIso8601String(),
            'emergency_count' => $activeEmergencies,
            'hikers' => $activeBookings->flatMap(function ($booking) use ($lastPositions, $gpsPointCounts, $lastCheckpoints, $activeSos, $memberNotesByPendaki, $canViewBooking) {
                $bookingUrl = $canViewBooking ? route('admin.destinasi.booking.show', $booking->id) : null;
                return $booking->pendakis->map(function ($pendaki) use ($booking, $bookingUrl, $lastPositions, $gpsPointCounts, $lastCheckpoints, $activeSos, $memberNotesByPendaki) {
                    $position = $lastPositions->get($pendaki->id);
                    $lastCheckpoint = $lastCheckpoints->get($booking->id . ':' . $pendaki->id);
                    $notes = $memberNotesByPendaki->get($pendaki->id, collect());
                    $checkpointPhase = $lastCheckpoint?->phase ?: 'naik';
                    return [
                        'id' => $pendaki->id,
                        'name' => $pendaki->fullName ?? 'Pendaki',
                        'gate' => $booking->gateMasuk?->nama ?? '',
                        'booking_url' => $bookingUrl,
                        'has_sos' => $activeSos->contains('id_pendaki', $pendaki->id),
                        'gps_point_count' => (int) ($gpsPointCounts->get($pendaki->id) ?? 0),
                        'gps_history_url' => route('admin.monitoring.gpsHistory', $pendaki->id),
                        'position' => $position ? [
                            'latitude' => (float) $position->latitude,
                            'longitude' => (float) $position->longitude,
                            'battery_level' => $position->battery_level,
                            'recorded_at' => $position->recorded_at->toIso8601String(),
                        ] : null,
                        'last_checkpoint' => $lastCheckpoint ? [
                            'post_name' => $lastCheckpoint->post?->nama ?? ('Pos #' . $lastCheckpoint->id_post),
                            'phase' => $checkpointPhase,
                            'phase_label' => $checkpointPhase === 'turun' ? 'Turun' : 'Naik',
                            'method' => $lastCheckpoint->method,
                            'checked_at' => $lastCheckpoint->checked_at?->toIso8601String(),
                        ] : null,
                        'member_notes' => $notes->map(fn ($note) => [
                            'post' => $note->post?->nama ?? ('Pos #' . $note->id_post),
                            'phase' => $note->phase,
                            'note' => $note->note,
                            'updated_at' => $note->updated_at?->toIso8601String(),
                        ])->values(),
                    ];
                });
            })->values(),
            'sos' => $activeSos->map(fn ($sos) => [
                'id' => $sos->id,
                'name' => $sos->pendaki?->fullName ?? 'Pendaki',
                'severity' => $sos->severity,
                'latitude' => (float) $sos->latitude,
                'longitude' => (float) $sos->longitude,
                'url' => route('admin.sos.detail', $sos->id),
            ])->values(),
            'posts' => $posts->map(fn ($post) => [
                'id' => $post->id, 'name' => $post->nama,
                'latitude' => (float) $post->latitude, 'longitude' => (float) $post->longitude,
                'radius' => (float) $post->radius_meter,
            ])->values(),
        ];

        if ($request->expectsJson()) {
            return response()->json($snapshot)->header('Cache-Control', 'no-store, private');
        }

        return view('etiket.admin.monitoring.index', compact('snapshot'));
    }

    /**
     * Recorded GPS point history on server for a single active hiker (scoped to admin's destinasis).
     * GET /admin/monitoring/hikers/{pendakiId}/gps-history
     */
    public function gpsHistory(Request $request, string $pendakiId)
    {
        $user = $request->user();
        $destinasiIds = $user->destinasis()->pluck('destinasis.id');

        $pendaki = gk_pendaki::where('id', $pendakiId)
            ->whereHas('booking', function ($q) use ($destinasiIds) {
                $q->where('status_booking', 6)
                    ->whereHas('gktiket', fn ($tq) => $tq->whereIn('id_destinasi', $destinasiIds));
            })
            ->with(['biodata', 'booking.gateMasuk'])
            ->first();

        if (! $pendaki) {
            abort(404);
        }

        $requestedLimit = (int) $request->query('limit', self::GPS_HISTORY_DEFAULT_LIMIT);
        $limit = max(1, min($requestedLimit > 0 ? $requestedLimit : self::GPS_HISTORY_DEFAULT_LIMIT, self::GPS_HISTORY_MAX_LIMIT));

        $baseQuery = GkTracking::where('id_pendaki', $pendaki->id)
            ->where('id_booking', $pendaki->booking_id)
            ->where('recorded_at', '<=', now())
            ->whereBetween('latitude', [-90, 90])
            ->whereBetween('longitude', [-180, 180]);

        $totalPoints = (clone $baseQuery)->count();

        $points = $baseQuery
            ->select('id', 'latitude', 'longitude', 'altitude', 'accuracy', 'battery_level', 'recorded_at')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'pendaki' => [
                'id' => $pendaki->id,
                'name' => $pendaki->fullName ?: 'Pendaki',
                'gate' => $pendaki->booking?->gateMasuk?->nama ?? '',
            ],
            'source' => 'server_gps_tracking',
            'total_points' => $totalPoints,
            'returned_points' => $points->count(),
            'truncated' => $totalPoints > $points->count(),
            'limit' => $limit,
            'points' => $points->map(fn ($row) => [
                'id' => $row->id,
                'latitude' => (float) $row->latitude,
                'longitude' => (float) $row->longitude,
                'altitude' => $row->altitude !== null ? (float) $row->altitude : null,
                'accuracy' => $row->accuracy !== null ? (float) $row->accuracy : null,
                'battery_level' => $row->battery_level,
                'recorded_at' => $row->recorded_at->toIso8601String(),
            ])->values(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
