<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Controllers\Cashier\Note;

use App\Adapters\In\Http\Controllers\Cashier\Note\Support\CreateTransactionWorkspaceDraftPayloadLoader;
use App\Adapters\In\Http\Support\HandsetRequestDetector;
use App\Application\Note\Services\CreateTransactionWorkspacePageDataBuilder;
use App\Ports\Out\UuidPort;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class CreateTransactionWorkspacePageController extends Controller
{
    public function __invoke(
        Request $request,
        \App\Core\Payment\Policies\DepositPolicy $policy,
        CreateTransactionWorkspacePageDataBuilder $builder,
        CreateTransactionWorkspaceDraftPayloadLoader $draftPayloads,
        HandsetRequestDetector $devices,
        UuidPort $uuid,
    ): View {
        $page = $builder->build();
        $defaultCustomerName = (string) $page['defaultCustomerName'];
        $admin = $request->routeIs('admin.notes.*');
        $area = $admin ? 'admin.notes.' : 'cashier.notes.';
        $productLookupEndpoint = route($area.'products.lookup');
        $packageLookupEndpoint = route($area.'packages.lookup');
        $serviceLookupEndpoint = route($area.'services.lookup');
        $serviceStoreEndpoint = route($area.'services.store');
        $oldInput = $request->session()->get('_old_input', []);
        $sessionHasOldInput = is_array($oldInput) && isset($oldInput['note']) && !array_key_exists('base_revision_id', $oldInput);
        $oldIdempotencyKey = $sessionHasOldInput ? ($oldInput['idempotency_key'] ?? null) : null;
        $idempotencyKey = is_string($oldIdempotencyKey) && trim($oldIdempotencyKey) !== ''
            ? trim($oldIdempotencyKey)
            : $uuid->generate();

        $draftPayload = $draftPayloads->load($request, $sessionHasOldInput);

        $oldNote = $sessionHasOldInput ? ($oldInput['note'] ?? null) : null;
        $oldItems = $sessionHasOldInput ? ($oldInput['items'] ?? null) : null;
        $oldInlinePayment = $sessionHasOldInput ? ($oldInput['inline_payment'] ?? null) : null;

        $noteFromDraft = is_array($draftPayload['note'] ?? null) ? $draftPayload['note'] : [];
        $itemsFromDraft = is_array($draftPayload['items'] ?? null) ? array_values($draftPayload['items']) : [];
        $inlinePaymentFromDraft = is_array($draftPayload['inline_payment'] ?? null) ? $draftPayload['inline_payment'] : [];

        $resolvedNote = is_array($oldNote) ? $oldNote : [
            'customer_name' => $noteFromDraft['customer_name'] ?? $defaultCustomerName,
            'customer_phone' => $noteFromDraft['customer_phone'] ?? '',
            'transaction_date' => $noteFromDraft['transaction_date'] ?? date('Y-m-d'),
        ];
        $resolvedItems = is_array($oldItems) ? array_values($oldItems) : $itemsFromDraft;
        $resolvedInlinePayment = is_array($oldInlinePayment) ? $oldInlinePayment : [
            'decision' => $inlinePaymentFromDraft['decision'] ?? 'skip',
            'payment_method' => $inlinePaymentFromDraft['payment_method'] ?? 'cash',
            // A saved cart has not collected any money yet. Default to the checkout date.
            'paid_at' => now()->toDateString(),
            'amount_paid_rupiah' => $inlinePaymentFromDraft['amount_paid_rupiah'] ?? '',
            'amount_received_rupiah' => $inlinePaymentFromDraft['amount_received_rupiah'] ?? '',
            'notes' => $inlinePaymentFromDraft['notes'] ?? '',
        ];

        $isHandset = $devices->isHandset($request);

        return view('cashier.notes.workspace.create', [
            'dpFloor' => $policy->floor,
            'dpCoversParts' => $policy->coverProducts,
            'formAction' => route($admin ? 'admin.notes.workspace.store' : 'notes.workspace.store'),
            'cancelAction' => route($area.'index'),
            'draftLoadEndpoint' => route($area.'workspace.draft.show'),
            'draftSaveEndpoint' => route($area.'workspace.draft.save'),
            'pageTitle' => 'Buat Nota',
            'oldNote' => $resolvedNote,
            'oldItems' => $resolvedItems,
            'oldInlinePayment' => $resolvedInlinePayment,
            'defaultCustomerName' => $defaultCustomerName,
            'productLookupEndpoint' => $productLookupEndpoint,
            'packageLookupEndpoint' => $packageLookupEndpoint,
            'serviceLookupEndpoint' => $serviceLookupEndpoint,
            'serviceStoreEndpoint' => $serviceStoreEndpoint,
            'idempotencyKey' => $idempotencyKey,
            'hasOldInput' => $sessionHasOldInput || $draftPayload !== [],
            'deviceClass' => $isHandset ? 'handset' : 'desktop',
            'presentationMode' => $isHandset ? 'simple' : 'detail',
        ] + $page);
    }
}
