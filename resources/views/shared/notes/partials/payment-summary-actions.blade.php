<div class="note-detail-payment-card">
  <div class="note-detail-payment-metrics">
    <div class="note-detail-payment-metric">
      <span>Total Revisi</span>
      <strong
        data-payment-aggregate="grand_total"
        data-rupiah="{{ $note['grand_total_rupiah'] }}"
      >{{ number_format($note['grand_total_rupiah'], 0, ',', '.') }}</strong>
    </div>

    @if (isset($note['current_total_rupiah']) && $note['current_total_rupiah'] !== $note['grand_total_rupiah'])
      <div class="note-detail-payment-metric">
        <span>Tagihan Aktif</span>
        <strong data-payment-aggregate="current_total" data-rupiah="{{ $note['current_total_rupiah'] }}">{{ number_format($note['current_total_rupiah'], 0, ',', '.') }}</strong>
      </div>
    @endif

    <div class="note-detail-payment-metric">
      <span>Dibayar</span>
      <strong
        data-payment-aggregate="net_paid"
        data-rupiah="{{ $note['net_paid_rupiah'] }}"
      >{{ number_format($note['net_paid_rupiah'], 0, ',', '.') }}</strong>
    </div>

    <div class="note-detail-payment-metric">
      <span>Refund rincian</span>
      <strong
        data-payment-aggregate="refunded"
        data-rupiah="{{ $note['total_refunded_rupiah'] }}"
      >{{ number_format($note['total_refunded_rupiah'], 0, ',', '.') }}</strong>
    </div>

    @if (($note['revision_refunded_rupiah'] ?? 0) > 0)
      <div class="note-detail-payment-metric">
        <span>Pengembalian revisi</span>
        <strong data-payment-aggregate="revision_refunded" data-rupiah="{{ $note['revision_refunded_rupiah'] }}">{{ number_format($note['revision_refunded_rupiah'], 0, ',', '.') }}</strong>
      </div>
    @endif

    <div class="note-detail-payment-metric note-detail-payment-metric--outstanding">
      <span>Sisa</span>
      <strong
        data-payment-aggregate="outstanding"
        data-rupiah="{{ $note['outstanding_rupiah'] }}"
      >{{ number_format($note['outstanding_rupiah'], 0, ',', '.') }}</strong>
    </div>
  </div>

  <span class="d-block mb-3 fw-semibold" data-payment-aggregate="status">{{ $note['payment_status_label'] ?? '-' }}</span>

  <div class="d-grid gap-2">
    @if ($note['can_edit_workspace'] ?? false)
      <a
        href="{{ route($detailConfig['workspace_edit_route'], ['noteId' => $note['id']]) }}"
        class="btn btn-primary"
      >
        Edit Nota
      </a>
      @if (collect($note['refund_rows'] ?? [])->contains(fn ($row) => ($row['store_stock_count'] ?? 0) > 0))
        <a href="{{ route($detailConfig['workspace_edit_route'], ['noteId' => $note['id'], 'exchange' => 1]) }}"
           class="btn btn-outline-primary">Tukar Barang</a>
      @endif
    @endif
    @if (($note['is_refunded'] ?? false) || ($note['total_refunded_rupiah'] ?? 0) > 0)
      <a href="{{ route(request()->routeIs('admin.notes.*') ? 'admin.notes.workspace.create' : 'cashier.notes.workspace.create') }}" class="btn btn-outline-primary">Buat Nota Baru</a>
    @endif

    @if ($note['can_show_payment_form'] ?? false)
      @if ($note['can_show_partial_payment_action'] ?? false)
        <button
          type="button"
          class="btn btn-primary js-open-payment-intent"
          data-bs-toggle="modal"
          data-bs-target="#note-payment-modal"
          data-payment-intent="pay"
          data-payment-preset="manual"
        >
          Bayar Sebagian
        </button>
      @endif

      @if ($note['can_show_settle_payment_action'] ?? false)
        <button
          type="button"
          class="btn btn-outline-primary js-open-payment-intent"
          data-bs-toggle="modal"
          data-bs-target="#note-payment-modal"
          data-payment-intent="settle"
          data-payment-preset="manual"
        >
          Lunasi
        </button>
      @endif
    @endif

    @if ($note['can_show_refund_form'] ?? false)
      <button
        type="button"
        class="btn btn-outline-danger opacity-50 disabled"
        data-bs-toggle="modal"
        data-bs-target="#note-refund-modal"
        id="note-refund-open-button"
        disabled
        aria-disabled="true"
      >
        Pengembalian Dana Rincian Terpilih
      </button>
    @endif
  </div>
</div>
