<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Controllers\Cashier\Note;

use App\Adapters\In\Http\Controllers\Cashier\Note\Support\EditTransactionWorkspaceDraftPayloadLoader;
use App\Adapters\In\Http\Support\HandsetRequestDetector;
use App\Application\Note\Services\EditTransactionWorkspacePageDataBuilder;
use App\Application\Note\Services\EnsureInitialNoteRevisionExists;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\Note\NoteRevisionReaderPort;
use App\Ports\Out\ProductCatalog\ProductReaderPort;
use App\Ports\Out\UuidPort;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class EditTransactionWorkspacePageController extends Controller
{
    public function __invoke(
        string $noteId,
        Request $request,
        EditTransactionWorkspacePageDataBuilder $builder,
        EditTransactionWorkspaceDraftPayloadLoader $draftPayloads,
        EnsureInitialNoteRevisionExists $ensureInitialRevision,
        NoteRevisionReaderPort $revisions,
        ProductReaderPort $products,
        HandsetRequestDetector $devices,
        UuidPort $uuid,
    ): View {
        $actorId = $request->user()?->getAuthIdentifier();
        $bootstrapRevisionId = trim($noteId) . '-r001';

        try {
            $ensureInitialRevision->handle(
                $noteId,
                $bootstrapRevisionId,
                $actorId !== null ? (string) $actorId : null,
            );
        } catch (DomainException $e) {
            abort(500, $e->getMessage());
        }

        $routeArea = $request->routeIs('admin.notes.*') ? 'admin' : 'cashier';
        $page = $builder->build($noteId, $routeArea);
        $fresh = $request->boolean('fresh');
        if ($fresh) {
            $request->session()->forget('_old_input');
        }
        $oldInput = $request->session()->get('_old_input', []);
        $oldBase = $oldInput['base_revision_id'] ?? null;
        $sessionHasOldInput = is_string($oldBase) && $oldBase !== '' && isset($oldInput['note'])
            && ($oldBase === $page['currentRevisionId'] || $revisions->findById($oldBase)?->noteRootId() === $noteId);
        $draftPayload = ($fresh || $request->boolean('exchange')) ? [] : $draftPayloads->load($request, $noteId, $sessionHasOldInput);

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
                $product = is_string($productId) ? $products->getById($productId) : null;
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
            : $uuid->generate();

        $baseRevisionId = $sessionHasOldInput
            ? (string) $request->old('base_revision_id', '')
            : ($draftPayload !== [] ? (string) ($draftPayload['base_revision_id'] ?? '') : $page['currentRevisionId']);

        return view('cashier.notes.workspace.create', array_replace($page, [
            'baseRevisionId' => $baseRevisionId,
            'noteId' => trim($noteId),
            'exchange' => $request->boolean('exchange'),
            'oldReason' => $sessionHasOldInput ? ($oldInput['reason'] ?? null) : ($request->boolean('exchange') ? 'Tukar barang' : null),
            'oldNote' => $resolvedNote,
            'oldItems' => $resolvedItems,
            'oldInlinePayment' => $resolvedInlinePayment,
            'idempotencyKey' => $idempotencyKey,
            'hasOldInput' => $fresh || $sessionHasOldInput || $draftPayload !== [],
            'deviceClass' => $devices->isHandset($request) ? 'handset' : 'desktop',
            'presentationMode' => 'detail',
        ]));
    }
}
