<?php

declare(strict_types=1);

namespace App\Application\Note\UseCases;

use App\Application\Note\Services\CreateNoteRevisionIdempotencyService;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\IdempotencyClaimConflictException;
use App\Application\Note\Services\DeleteTransactionWorkspaceDraftOperation;
use App\Ports\Out\TransactionManagerPort;
use Throwable;

final class CreateNoteRevisionHandler
{
    public function __construct(
        private readonly CreateNoteRevisionWorkflow $workflow,
        private readonly CreateNoteRevisionIdempotencyService $idempotency,
        private readonly DeleteTransactionWorkspaceDraftOperation $drafts,
        private readonly TransactionManagerPort $transactions,
    ) {}

    /** @param array<string, mixed> $payload */
    public function handle(
        string $noteRootId,
        array $payload,
        ?string $actorId = null,
        bool $enforceWorkspaceEditability = true,
        bool $clearEditDraft = false,
        string $sourceChannel = 'transaction_workspace',
    ): CreateNoteRevisionResult {
        $started = false;
        $payload['_note_root_id'] = trim($noteRootId);
        $payload['_actor_id'] = trim((string) $actorId);

        $replayed = $this->idempotency->replay($payload);

        if ($replayed !== null) {
            return $replayed;
        }

        try {
            $this->transactions->begin();
            $started = true;
            $this->idempotency->start($payload);

            $result = $this->workflow->execute(
                $noteRootId,
                $payload,
                $actorId,
                $enforceWorkspaceEditability,
                sourceChannel: $sourceChannel,
            );

            if ($result->isFailure()) {
                $this->transactions->rollBack();

                return $result;
            }
            $this->idempotency->succeed($payload, trim($noteRootId), $result);

            $draftActor = $payload['_actor_id'];
            if ($draftActor !== '' && $clearEditDraft) {
                $this->drafts->deleteForActorAndWorkspace($draftActor, 'edit:'.trim($noteRootId));
            }
            $this->transactions->commit();

            return $result;
        } catch (IdempotencyClaimConflictException $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            // The unique insert already waited for the competing transaction.
            // Read its committed result only after discarding this transaction's snapshot.
            $winner = $this->idempotency->replay($payload);
            if ($winner !== null) {
                return $winner;
            }

            throw $e;
        } catch (DomainException $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            return CreateNoteRevisionResult::failure($e->getMessage());
        } catch (Throwable $e) {
            if ($started) {
                $this->transactions->rollBack();
            }

            throw $e;
        }
    }
}
