@extends('layouts.app')
@include('layouts.partials.date-picker-assets')

@section('title', $pageTitle)
@section('heading', $pageTitle)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/static/css/cashier-note-history.css') }}?v={{ config('app.asset_version') }}">
@endpush

@section('content')
<section class="section">
    <div class="card">
        <div class="card-header d-grid gap-3">
            <div class="d-flex flex-column flex-md-row justify-content-end gap-2 align-items-stretch">
                <form id="admin-note-search-form" class="m-0 d-flex flex-grow-1" role="search">
                    <input
                        type="search"
                        aria-label="Cari nota"
                        id="admin-note-search-input"
                        class="form-control py-2"
                        placeholder="Cari pelanggan, no. HP, atau rincian"
                        autocomplete="off"
                        value="{{ $filters['search'] }}"
                        style="min-height: 40px;"
                    >
                </form>

                <button type="button" id="open-admin-note-filter" class="btn btn-light-secondary py-2">
                    Filter
                </button>
                @if ($canCreateNote)
                    <a href="{{ route('admin.notes.workspace.create') }}" class="btn btn-primary cashier-note-create-action">Tambah Nota</a>
                @endif
            </div>
            @include('shared.notes.partials.history-payment-filter')
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-lg" id="admin-note-table">
                    <thead>
                        <tr class="text-nowrap">
                            <th style="width: 64px;">No</th>
                            <th>
                                <button type="button" class="btn btn-link p-0 text-decoration-none" data-sort-by="customer_name">
                                    Pelanggan
                                    <span class="ms-1 text-muted" data-sort-indicator="customer_name">↕</span>
                                </button>
                            </th>
                            <th>
                                <button type="button" class="btn btn-link p-0 text-decoration-none" data-sort-by="created_at">
                                    Dibuat
                                    <span class="ms-1 text-muted" data-sort-indicator="created_at">↕</span>
                                </button>
                            </th>
                            <th>Rincian</th>
                            <th class="text-end">
                                <button type="button" class="btn btn-link p-0 text-decoration-none" data-sort-by="total_rupiah">
                                    Total
                                    <span class="ms-1 text-muted" data-sort-indicator="total_rupiah">↕</span>
                                </button>
                            </th>
                            <th class="text-end">
                                <button type="button" class="btn btn-link p-0 text-decoration-none" data-sort-by="net_paid_rupiah">
                                    Dibayar
                                    <span class="ms-1 text-muted" data-sort-indicator="net_paid_rupiah">↕</span>
                                </button>
                            </th>
                            <th class="text-end">
                                <button type="button" class="btn btn-link p-0 text-decoration-none" data-sort-by="outstanding_rupiah">
                                    Sisa
                                    <span class="ms-1 text-muted" data-sort-indicator="outstanding_rupiah">↕</span>
                                </button>
                            </th>
                            <th class="text-center" style="width: 96px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="admin-note-table-body">
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                Sedang menyiapkan daftar nota...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mt-3">
                <small id="admin-note-table-summary" class="text-muted">
                    Memuat ringkasan daftar nota...
                </small>
                <div id="admin-note-table-pagination"></div>
            </div>
        </div>
    </div>

    @include('admin.notes.partials.filter-drawer')
</section>

<script id="admin-note-index-config" type="application/json">@json([
    'endpoint' => route('admin.notes.table'),
    'filters' => $filters,
])</script>
@push('scripts')
<script src="{{ asset('assets/static/js/pages/admin-note-index.js') }}?v={{ config('app.asset_version') }}"></script>
@endpush

@endsection
