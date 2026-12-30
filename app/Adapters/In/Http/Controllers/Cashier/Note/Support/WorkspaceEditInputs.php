<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Controllers\Cashier\Note\Support;

use App\Ports\Out\Note\NoteRevisionReaderPort;
use App\Ports\Out\ProductCatalog\ProductReaderPort;
use App\Ports\Out\UuidPort;
use Illuminate\Http\Request;

final readonly class WorkspaceEditInputs
{
    public function __construct(
        private EditTransactionWorkspaceDraftPayloadLoader $draftPayloads,
        private NoteRevisionReaderPort $revisions,
        private ProductReaderPort $products,
        private UuidPort $uuid,
    ) {}

    public function resolve(Request $request, string $noteId, array $page): array
    {
        $fresh = $request->boolean('fresh');
        if ($fresh) {
            $request->session()->forget('_old_input');
        }
        $oldInput = $request->session()->get('_old_input', []);
        $oldBase = $oldInput['base_revision_id'] ?? null;
        $sessionHasOldInput = is_string($oldBase) && $oldBase !== '' && isset($oldInput['note'])
            && ($oldBase === $page['currentRevisionId'] || $this->revisions->findById($oldBase)?->noteRootId() === $noteId);
        $draftPayload = ($fresh || $request->boolean('exchange')) ? [] : $this->draftPayloads->load($request, $noteId, $sessionHasOldInput);

        $oldNote = $sessionHasOldInput ? ($oldInput['note'] ?? null) : null;
        $oldItems = $sessionHasOldInput ? ($oldInput['items'] ?? null) : null;
        $oldInlinePayment = $sessionHasOldInput ? ($oldInput['inline_payment'] ?? null) : null;

        $noteFromDraft = is_array($draftPayload['note'] ?? null) ? $draftPayload['note'] : [];
        $itemsFromDraft = is_array($draftPayload['items'] ?? null) ? array_values($draftPayload['items']) : [];
        $inlinePaymentFromDraft = is_array($draftPayload['inline_payment'] ?? null) ? $draftPayload['inline_payment'] : [];

        $resolvedNote = is_array($oldNote)
            ? $oldNote
            : (is_array($page['oldNote'] ?? null) ? array_replace($page['oldNote'], $noteFromDraft) : $noteFromDraft);
        $resolvedItems = is_array($oldItems)
            ? array_values($oldItems)
            : ($itemsFromDraft !== [] ? $itemsFromDraft : (is_array($page['oldItems'] ?? null) ? array_values($page['oldItems']) : []));
        // A failed submit posts IDs without the labels needed to review the correction.
        if ($sessionHasOldInput || $itemsFromDraft !== []) {
            foreach ($resolvedItems as $index => $item) {
                if (($item['entry_mode'] ?? '') !== 'product') {
                    continue;
                }
                $productId = $item['product_lines'][0]['product_id'] ?? null;
                $product = is_string($productId) ? $this->products->getById($productId) : null;
                if ($product !== null) {
                    $resolvedItems[$index]['selected_label'] = $product->namaBarang();
                    $resolvedItems[$index]['product_lines'][0]['catalog_price_rupiah'] = $product->hargaJual()->amount();
                }
            }
        }
        $resolvedInlinePayment = is_array($oldInlinePayment)
            ? $oldInlinePayment
            : $inlinePaymentFromDraft;

        $oldIdempotencyKey = $sessionHasOldInput ? ($oldInput['idempotency_key'] ?? null) : null;
        $idempotencyKey = is_string($oldIdempotencyKey) && trim($oldIdempotencyKey) !== ''
            ? trim($oldIdempotencyKey)
            : $this->uuid->generate();

        $baseRevisionId = $sessionHasOldInput
            ? (string) $request->old('base_revision_id', '')
            : ($draftPayload !== [] ? (string) ($draftPayload['base_revision_id'] ?? '') : $page['currentRevisionId']);

        return [
            'baseRevisionId' => $baseRevisionId,
            'oldReason' => $sessionHasOldInput ? ($oldInput['reason'] ?? null) : ($request->boolean('exchange') ? 'Tukar barang' : null),
            'oldNote' => $resolvedNote,
            'oldItems' => $resolvedItems,
            'oldInlinePayment' => $resolvedInlinePayment,
            'idempotencyKey' => $idempotencyKey,
            'hasOldInput' => $fresh || $sessionHasOldInput || $draftPayload !== [],
        ];
    }
}
