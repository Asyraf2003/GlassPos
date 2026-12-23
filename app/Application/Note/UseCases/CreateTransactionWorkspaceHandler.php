<?php

declare(strict_types=1);

namespace App\Application\Note\UseCases;

use App\Application\Note\Services\CreateTransactionWorkspaceAuditPayloadBuilder;
use App\Application\Note\Services\CreateTransactionWorkspaceInlinePaymentRecorder;
use App\Application\Note\Services\CreateTransactionWorkspaceIdempotencyService;
use App\Application\Note\Services\CreateTransactionWorkspaceNoteFactory;
use App\Application\Note\Services\CreateTransactionWorkspaceResultBuilder;
use App\Application\Note\Services\CreateTransactionWorkspaceWorkItemPersister;
use App\Application\Note\Services\CreateTransactionWorkspaceInitialRevisionBootstrapper;
use App\Application\Note\Services\NoteHistoryProjectionService;
use App\Application\Shared\DTO\Result;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\AuditLogPort;
use App\Ports\Out\IdempotencyClaimConflictException;
use App\Ports\Out\Note\NoteWriterPort;
use App\Application\Note\Services\DeleteTransactionWorkspaceDraftOperation;
use App\Ports\Out\TransactionManagerPort;
use Throwable;

final class CreateTransactionWorkspaceHandler
{
    public function __construct(
        private readonly NoteWriterPort $notes,
        private readonly CreateTransactionWorkspaceIdempotencyService $idempotency,
        private readonly DeleteTransactionWorkspaceDraftOperation $drafts,
        private readonly TransactionManagerPort $transactions,
        private readonly CreateTransactionWorkspaceNoteFactory $noteFactory,
        private readonly CreateTransactionWorkspaceWorkItemPersister $items,
        private readonly CreateTransactionWorkspaceInlinePaymentRecorder $payments,
        private readonly CreateTransactionWorkspaceAuditPayloadBuilder $auditPayloads,
        private readonly CreateTransactionWorkspaceResultBuilder $results,
        private readonly AuditLogPort $audit,
        private readonly NoteHistoryProjectionService $projection,
        private readonly CreateTransactionWorkspaceInitialRevisionBootstrapper $initialRevision,
    ) {
    }

    public function handle(array $payload, string $sourceChannel = 'transaction_workspace'): Result
    {
        $started = false;
        $replayed = $this->idempotency->replay($payload);

        if ($replayed !== null) {
            return $replayed;
        }

        try {
            $this->transactions->begin();
            $started = true;
            $this->idempotency->start($payload);

            $note = $this->noteFactory->make((array) ($payload['note'] ?? []));
            $this->notes->create($note);

            $actorId = is_string($payload['_actor_id'] ?? null) ? trim($payload['_actor_id']) : null;
            $persistedItems = $this->items->persist($note, $payload['items'] ?? [], actorId: $actorId, sourceChannel: $sourceChannel);
            $this->notes->updateTotal($note);

            $revisionId = $this->initialRevision->bootstrap($note, $actorId);
            $auditContext = [
                'actor_id' => $actorId,
                'revision_id' => $revisionId,
                'source_channel' => $sourceChannel,
            ];

            $paymentSummary = $this->payments->record($note, $payload['inline_payment'] ?? [], $auditContext);
            $this->audit->record(
                'transaction_workspace_created',
                $auditContext + $this->auditPayloads->build(
                    $note,
                    $persistedItems->itemsCount(),
                    $paymentSummary,
                    $persistedItems->packageAllocations()
                )
            );

            $this->projection->syncNote($note->id());

            $result = $this->results->build($note, $paymentSummary);

            $this->idempotency->succeed($payload, $result);
            $draftActor = trim((string) ($payload['_actor_id'] ?? ''));
            if ($draftActor !== '' && $sourceChannel === 'transaction_workspace') {
                $this->drafts->deleteForActorAndWorkspace($draftActor, 'create');
            }
            $this->transactions->commit();

            return $result;
        } catch (IdempotencyClaimConflictException $e) {
            $this->transactions->rollBack();

            return $this->idempotency->replay($payload) ?? throw $e;
        } catch (DomainException $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            return Result::failure($e->getMessage(), ['note' => ['INVALID_WORKSPACE']]);
        } catch (Throwable $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            throw $e;
        }
    }
}
