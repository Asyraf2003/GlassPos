<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Controllers\Admin\Note;

use App\Ports\Out\IdentityAccess\AdminTransactionCapabilityStatePort;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class NoteHistoryPageController extends Controller
{
    public function __invoke(Request $request, AdminTransactionCapabilityStatePort $capabilities): View
    {
        $search = $this->resolveString($request, 'search') ?? '';

        $filters = [
            'date_from' => $this->resolveString($request, 'date_from') ?? '',
            'date_to' => $this->resolveString($request, 'date_to') ?? '',
            'search' => $search,
            'bucket' => $this->resolveString($request, 'bucket') ?? 'all',
            'line_status' => $this->resolveString($request, 'line_status') ?? '',
            'sort_by' => $this->resolveString($request, 'sort_by') ?? ($search !== '' ? 'relevance' : 'created_at'),
            'sort_dir' => $this->resolveString($request, 'sort_dir') ?? ($search !== '' ? 'asc' : 'desc'),
        ];

        return view('admin.notes.index', [
            'canCreateNote' => $capabilities->getByActorId((string) $request->user()->getAuthIdentifier())->isActive(),
            'pageTitle' => 'Daftar Nota',
            'filters' => $filters,
        ]);
    }

    private function resolveString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
