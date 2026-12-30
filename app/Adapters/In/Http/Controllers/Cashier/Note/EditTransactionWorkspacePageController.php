<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Controllers\Cashier\Note;

use App\Adapters\In\Http\Support\HandsetRequestDetector;
use App\Application\Note\Services\EditTransactionWorkspacePageDataBuilder;
use App\Application\Note\Services\EnsureInitialNoteRevisionExists;
use App\Core\Shared\Exceptions\DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class EditTransactionWorkspacePageController extends Controller
{
    public function __invoke(
        string $noteId,
        Request $request,
        \App\Core\Payment\Policies\DepositPolicy $policy,
        \App\Adapters\In\Http\Controllers\Cashier\Note\Support\WorkspaceEditInputs $inputs,
        \App\Ports\Out\Note\NoteReaderPort $notes,
        EditTransactionWorkspacePageDataBuilder $builder,
        EnsureInitialNoteRevisionExists $ensureInitialRevision,
        HandsetRequestDetector $devices,
    ): View|\Illuminate\Http\RedirectResponse {
        if ($notes->getById($noteId)?->isRefunded()) {
            $area = $request->routeIs('admin.notes.*') ? 'admin' : 'cashier';

            return redirect()->route($area.'.notes.show', $noteId)->with('info', 'Semua rincian sudah dibatalkan. Buat nota baru.');
        }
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
        return view('cashier.notes.workspace.create', array_replace($page, [
            'dpFloor' => $policy->floor,
            'dpCoversParts' => $policy->coverProducts,
            ...$inputs->resolve($request, $noteId, $page),
            'noteId' => trim($noteId),
            'exchange' => $request->boolean('exchange'),
            'deviceClass' => $devices->isHandset($request) ? 'handset' : 'desktop',
            'presentationMode' => 'detail',
        ]));
    }
}
