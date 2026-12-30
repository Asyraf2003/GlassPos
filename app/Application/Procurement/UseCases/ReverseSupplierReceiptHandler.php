<?php

declare(strict_types=1);

namespace App\Application\Procurement\UseCases;

use App\Application\Procurement\Services\SupplierInvoiceListProjectionService;
use App\Application\Procurement\Services\SupplierInvoiceRevisionDeltaStockGuard;
use App\Application\Procurement\Services\SupplierInvoiceRevisionInventoryEffectsApplier;
use App\Application\Procurement\Services\SupplierReceiptReversalDeltaMovementsBuilder;
use App\Application\Procurement\Services\SupplierReceiptReversalPreflight;
use App\Application\Procurement\Services\SupplierReceiptReversalRecorder;
use App\Application\Shared\DTO\Result;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\TransactionManagerPort;
use Throwable;

final class ReverseSupplierReceiptHandler
{
    public function __construct(
        private readonly SupplierReceiptReversalPreflight $preflight,
        private readonly SupplierReceiptReversalDeltaMovementsBuilder $deltaMovements,
        private readonly SupplierInvoiceRevisionDeltaStockGuard $deltaStockGuard,
        private readonly SupplierInvoiceRevisionInventoryEffectsApplier $inventoryEffects,
        private readonly TransactionManagerPort $transactions,
        private readonly SupplierReceiptReversalRecorder $recorder,
        private readonly SupplierInvoiceListProjectionService $projection,
    ) {
    }

    private function rollbackAndReturn(Result $result, bool &$started): Result
    {
        $this->transactions->rollBack();
        $started = false;

        return $result;
    }

    public function handle(string $supplierReceiptId, string $reversedAt, string $reason, string $actorId): Result
    {
        $started = false;

        try {
            $this->transactions->begin();
            $started = true;

            $prepared = $this->preflight->prepare($supplierReceiptId, $reversedAt, $actorId);
            if ($prepared->isFailure()) {
                return $this->rollbackAndReturn($prepared, $started);
            }

            $data = $prepared->data();
            $date = $data['reversed_at'];
            $deltaMovements = $this->deltaMovements->build((string) $data['supplier_receipt_id'], $date);

            if (! $this->deltaStockGuard->canApplyWithoutNegativeStock($deltaMovements)) {
                return $this->rollbackAndReturn(Result::failure(
                    'Reversal penerimaan supplier akan membuat stok product menjadi negatif.',
                    ['supplier_receipt_reversal' => ['SUPPLIER_RECEIPT_REVERSAL_NEGATIVE_STOCK']],
                ), $started);
            }

            $effects = $this->inventoryEffects->apply($deltaMovements);
            if ($effects->isFailure()) {
                return $this->rollbackAndReturn(Result::failure(
                    'Proyeksi inventory gagal diperbarui setelah reversal penerimaan supplier.',
                    ['supplier_receipt_reversal' => ['SUPPLIER_RECEIPT_REVERSAL_INVENTORY_REBUILD_FAILED']],
                ), $started);
            }

            $reversalId = $this->recorder->record(
                (string) $data['supplier_receipt_id'],
                (string) $data['supplier_invoice_id'],
                $reason,
                (string) $data['actor_id'],
                $date,
                count($deltaMovements),
            );

            $this->projection->syncInvoice((string) $data['supplier_invoice_id']);
            $this->transactions->commit();

            return Result::success(['id' => $reversalId], 'Reversal penerimaan supplier berhasil dicatat.');
        } catch (DomainException $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            return Result::failure($e->getMessage(), ['supplier_receipt_reversal' => ['INVALID_SUPPLIER_RECEIPT_REVERSAL']]);
        } catch (Throwable $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            throw $e;
        }
    }
}
