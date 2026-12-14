@extends('etiket.admin.template.index')

@section('css')
<style>
    .sos-active { border-left: 4px solid #dc3545; }
    .sos-acknowledged { border-left: 4px solid #ffc107; }
    .sos-dispatched { border-left: 4px solid #0d6efd; }
    .severity-high { color: #dc3545; font-weight: bold; }
    .severity-medium { color: #fd7e14; font-weight: bold; }
    .severity-low { color: #ffc107; font-weight: bold; }
    .disaster-thumb {
        width: 64px;
        height: 64px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid #dee2e6;
        cursor: pointer;
    }
    .disaster-desc {
        max-width: 280px;
        white-space: pre-line;
    }
</style>
@endsection

@section('main')
<div class="row" data-admin-live="sos-list">
    <div class="col-12 mb-3">
        <h4 class="fw-semibold">
            <i class="ti ti-urgent me-2"></i>SOS Management
            @if($activeCount > 0)
                <span class="badge bg-danger ms-2">{{ $activeCount }} Aktif</span>
            @endif
        </h4>
    </div>

    {{-- Active SOS List --}}
    <div class="col-12 mb-4">
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">Daftar SOS</h5>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Severity</th>
                                <th>Pendaki</th>
                                <th>Pesan</th>
                                <th>Lokasi</th>
                                <th>Waktu</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($sosList as $sos)
                            <tr class="sos-{{ $sos->status }}">
                                <td><span class="badge bg-{{ $sos->status === 'active' ? 'danger' : ($sos->status === 'acknowledged' ? 'warning' : ($sos->status === 'dispatched' ? 'primary' : 'success')) }}">{{ ucfirst($sos->status) }}</span></td>
                                <td><span class="severity-{{ $sos->severity }}">{{ strtoupper($sos->severity) }}</span></td>
                                <td>{{ $sos->pendaki?->biodata?->first_name ?? '-' }}</td>
                                <td>{{ Str::limit($sos->message, 50) ?? '-' }}</td>
                                <td><small>{{ $sos->latitude }}, {{ $sos->longitude }}</small></td>
                                <td>{{ $sos->created_at->format('d/m H:i') }}</td>
                                <td>
                                    <a href="{{ route('admin.sos.detail', $sos->id) }}" class="btn btn-sm btn-info"><i class="ti ti-eye"></i></a>
                                    @if($sos->status === 'active')
                                    <form action="{{ route('admin.sos.updateStatus', $sos->id) }}" method="POST" class="d-inline">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="status" value="acknowledged">
                                        <button class="btn btn-sm btn-warning">ACK</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="7" class="text-center text-muted">Tidak ada SOS</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $sosList->links() }}
            </div>
        </div>
    </div>

    {{-- Pending Disaster Reports --}}
    @if($disasterReports->count() > 0)
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">Laporan Bencana (Pending)</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr><th>Potensi</th><th>Deskripsi</th><th>Lampiran</th><th>Lokasi</th><th>Pelapor</th><th>Waktu</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            @foreach($disasterReports as $report)
                            @php
                                $lampiranUrl = null;
                                if (filled($report->lampiran)) {
                                    if (str_starts_with($report->lampiran, 'http://') || str_starts_with($report->lampiran, 'https://')) {
                                        $lampiranUrl = $report->lampiran;
                                    } else {
                                        $cleanPath = ltrim($report->lampiran, '/');
                                        $lampiranUrl = str_starts_with($cleanPath, 'storage/')
                                            ? asset($cleanPath)
                                            : asset('storage/' . $cleanPath);
                                    }
                                }
                            @endphp
                            <tr>
                                <td>{{ $report->potensi_bencana }}</td>
                                <td class="disaster-desc">
                                    @if(filled($report->deskripsi))
                                        {{ $report->deskripsi }}
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if($lampiranUrl)
                                        <button type="button"
                                                class="btn btn-link p-0 border-0 text-decoration-none js-view-disaster-attachment"
                                                title="Lihat foto lampiran"
                                                aria-label="Lihat foto lampiran {{ $report->potensi_bencana }}"
                                                data-image-url="{{ $lampiranUrl }}"
                                                data-title="{{ $report->potensi_bencana }}"
                                                data-lokasi="{{ $report->lokasi ?? '-' }}"
                                                data-description="{{ $report->deskripsi ?? '' }}">
                                            <img src="{{ $lampiranUrl }}" alt="Lampiran {{ $report->potensi_bencana }}" class="disaster-thumb" loading="lazy">
                                        </button>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $report->lokasi }}</div>
                                    @if(is_numeric($report->latitude) && is_numeric($report->longitude))
                                        @php
                                            $lat = number_format((float) $report->latitude, 5, '.', '');
                                            $lon = number_format((float) $report->longitude, 5, '.', '');
                                        @endphp
                                        <small class="text-muted d-block">
                                            GPS: {{ $lat }}, {{ $lon }}
                                            <a href="https://www.openstreetmap.org/?mlat={{ $lat }}&mlon={{ $lon }}#map=15/{{ $lat }}/{{ $lon }}"
                                               target="_blank" rel="noopener noreferrer" class="ms-1">Peta</a>
                                        </small>
                                        @if($report->location_recorded_at)
                                            <small class="text-muted d-block">Direkam {{ $report->location_recorded_at->format('d/m H:i') }} WIB</small>
                                        @endif
                                    @else
                                        <small class="text-muted d-block">Koordinat tidak tersedia</small>
                                    @endif
                                </td>
                                <td>{{ $report->user?->biodata?->first_name ?? '-' }}</td>
                                <td>{{ $report->created_at->format('d/m H:i') }}</td>
                                <td style="min-width: 220px;">
                                    <form action="{{ route('admin.disaster-report.verify', $report->id) }}" method="POST">
                                        @csrf @method('PUT')
                                        <input type="text"
                                               name="notes"
                                               maxlength="1000"
                                               class="form-control form-control-sm mb-2"
                                               placeholder="Catatan verifikasi (opsional)">
                                        <div class="d-flex gap-1">
                                            <button type="submit" name="status" value="verified" class="btn btn-sm btn-success">Verifikasi</button>
                                            <button type="submit" name="status" value="rejected" class="btn btn-sm btn-secondary">Tolak</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Disaster Report History (Verified / Rejected) --}}
    <div class="col-12 mt-4">
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">Riwayat Laporan Bencana (Terverifikasi / Ditolak)</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Potensi</th>
                                <th>Deskripsi</th>
                                <th>Lampiran</th>
                                <th>Lokasi &amp; Koordinat</th>
                                <th>Pelapor</th>
                                <th>Verifikasi</th>
                                <th>Catatan Verifikasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($disasterReportHistory as $report)
                            @php
                                $lampiranUrl = null;
                                if (filled($report->lampiran)) {
                                    if (str_starts_with($report->lampiran, 'http://') || str_starts_with($report->lampiran, 'https://')) {
                                        $lampiranUrl = $report->lampiran;
                                    } else {
                                        $cleanPath = ltrim($report->lampiran, '/');
                                        $lampiranUrl = str_starts_with($cleanPath, 'storage/')
                                            ? asset($cleanPath)
                                            : asset('storage/' . $cleanPath);
                                    }
                                }
                                $verifierName = $report->verifiedBy?->biodata?->first_name
                                    ?? $report->verifiedBy?->email
                                    ?? '-';
                            @endphp
                            <tr>
                                <td>
                                    @if($report->status === 'verified')
                                        <span class="badge bg-success">Terverifikasi</span>
                                    @else
                                        <span class="badge bg-secondary">Ditolak</span>
                                    @endif
                                </td>
                                <td>{{ $report->potensi_bencana }}</td>
                                <td class="disaster-desc">
                                    @if(filled($report->deskripsi))
                                        {{ $report->deskripsi }}
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if($lampiranUrl)
                                        <button type="button"
                                                class="btn btn-link p-0 border-0 text-decoration-none js-view-disaster-attachment"
                                                title="Lihat foto lampiran"
                                                aria-label="Lihat foto lampiran {{ $report->potensi_bencana }}"
                                                data-image-url="{{ $lampiranUrl }}"
                                                data-title="{{ $report->potensi_bencana }}"
                                                data-lokasi="{{ $report->lokasi ?? '-' }}"
                                                data-description="{{ $report->deskripsi ?? '' }}">
                                            <img src="{{ $lampiranUrl }}" alt="Lampiran {{ $report->potensi_bencana }}" class="disaster-thumb" loading="lazy">
                                        </button>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $report->lokasi }}</div>
                                    @if(is_numeric($report->latitude) && is_numeric($report->longitude))
                                        @php
                                            $lat = number_format((float) $report->latitude, 5, '.', '');
                                            $lon = number_format((float) $report->longitude, 5, '.', '');
                                        @endphp
                                        <small class="text-muted d-block">
                                            GPS: {{ $lat }}, {{ $lon }}
                                            <a href="https://www.openstreetmap.org/?mlat={{ $lat }}&mlon={{ $lon }}#map=15/{{ $lat }}/{{ $lon }}"
                                               target="_blank" rel="noopener noreferrer" class="ms-1">Peta</a>
                                        </small>
                                        @if($report->location_recorded_at)
                                            <small class="text-muted d-block">Direkam {{ $report->location_recorded_at->format('d/m H:i') }} WIB</small>
                                        @endif
                                    @else
                                        <small class="text-muted d-block">Koordinat tidak tersedia</small>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $report->user?->biodata?->first_name ?? '-' }}</div>
                                    <small class="text-muted">{{ $report->created_at?->format('d/m/Y H:i') }} WIB</small>
                                </td>
                                <td>
                                    <div>{{ $verifierName }}</div>
                                    <small class="text-muted">{{ $report->verified_at?->format('d/m/Y H:i') ? $report->verified_at->format('d/m/Y H:i') . ' WIB' : '-' }}</small>
                                </td>
                                <td class="disaster-desc">
                                    @if(filled($report->notes))
                                        {{ $report->notes }}
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="8" class="text-center text-muted">Belum ada riwayat laporan bencana yang diproses.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $disasterReportHistory->appends(request()->except('disaster_page'))->links() }}
            </div>
        </div>
    </div>
</div>

{{-- Modal pratinjau lampiran di luar data-admin-live agar tetap stabil saat auto-refresh --}}
<div class="modal fade" id="disasterAttachmentModal" tabindex="-1" aria-labelledby="disasterAttachmentTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="disasterAttachmentTitle">Lampiran Laporan Bencana</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center">
                <p class="text-muted small mb-2" id="disasterAttachmentMeta"></p>
                <img id="disasterAttachmentImg" src="" alt="Lampiran laporan bencana" class="img-fluid rounded border mb-2" style="max-height: 70vh;">
                <p class="text-start small mb-0 mt-2 d-none" id="disasterAttachmentDesc" style="white-space: pre-line;"></p>
            </div>
            <div class="modal-footer justify-content-between">
                <a id="disasterAttachmentOpenTab" href="#" target="_blank" rel="noopener" class="btn btn-outline-primary">Buka di Tab Baru</a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
document.addEventListener('click', function (event) {
    const trigger = event.target.closest('.js-view-disaster-attachment');
    if (!trigger) return;
    const url = trigger.dataset.imageUrl || '';
    if (!url) return;
    const title = trigger.dataset.title || 'Lampiran Laporan Bencana';
    const lokasi = trigger.dataset.lokasi || '-';
    const desc = (trigger.dataset.description || '').trim();

    document.getElementById('disasterAttachmentTitle').textContent = title;
    document.getElementById('disasterAttachmentMeta').textContent = 'Lokasi: ' + lokasi;
    const img = document.getElementById('disasterAttachmentImg');
    img.src = url;
    img.alt = 'Lampiran ' + title;
    document.getElementById('disasterAttachmentOpenTab').href = url;

    const descEl = document.getElementById('disasterAttachmentDesc');
    if (desc) {
        descEl.textContent = desc;
        descEl.classList.remove('d-none');
    } else {
        descEl.textContent = '';
        descEl.classList.add('d-none');
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('disasterAttachmentModal')).show();
});
</script>
@endsection
