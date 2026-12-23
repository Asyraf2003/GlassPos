<?php

declare(strict_types=1);

namespace Tests\Feature\AuditLog;

use App\Adapters\Out\Persistence\Eloquent\IdentityAccess\EloquentUser as User;
use App\Core\Note\WorkItem\ServiceDetail;
use App\Core\Note\WorkItem\WorkItem;
use Tests\Support\SeedsMinimalNotePaymentFixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AdminAuditLogTableAndDetailFeatureTest extends TestCase
{
    use RefreshDatabase;
    use SeedsMinimalNotePaymentFixture;

    public function test_table_search_prioritizes_exact_event_before_newer_context_fallback(): void
    {
        $admin = $this->admin();
        $exactId = DB::table('audit_logs')->insertGetId([
            'event' => 'FOCUS_EVENT',
            'context' => json_encode(['reason' => 'Older exact identity'], JSON_THROW_ON_ERROR),
            'created_at' => '2026-04-26 10:00:00',
        ]);
        DB::table('audit_logs')->insert([
            'event' => 'other_event',
            'context' => json_encode(['reason' => 'Newer broad FOCUS_EVENT context'], JSON_THROW_ON_ERROR),
            'created_at' => '2026-04-26 12:00:00',
        ]);

        $response = $this->actingAs($admin)->getJson(route('admin.audit-logs.table', ['q' => 'FOCUS_EVENT']));

        $response->assertOk();
        $response->assertJsonPath('data.rows.0.id', (string) $exactId);
        $response->assertJsonPath('data.meta.per_page', 20);
        $response->assertJsonMissingPath('data.rows.0.context_json');
    }

    public function test_index_replaces_raw_context_with_detail_action_and_detail_escapes_pretty_json(): void
    {
        $admin = $this->admin();
        $id = DB::table('audit_logs')->insertGetId([
            'event' => 'unsafe_context_recorded',
            'context' => json_encode(['unsafe' => '<script>alert("audit")</script>', 'nested' => ['proof' => true]], JSON_THROW_ON_ERROR),
            'created_at' => '2026-04-26 10:00:00',
        ]);

        $index = $this->actingAs($admin)->get(route('admin.audit-logs.index'));
        $index->assertOk();
        $index->assertDontSee('<script>alert("audit")</script>', false);
        $index->assertSee(route('admin.audit-logs.show', ['source' => 'audit_logs', 'auditId' => $id]), false);

        $detail = $this->actingAs($admin)->get(route('admin.audit-logs.show', ['source' => 'audit_logs', 'auditId' => $id]));
        $detail->assertOk();
        $detail->assertSee('&lt;script&gt;', false);
        $detail->assertDontSee('<script>alert("audit")</script>', false);
        $detail->assertSee('&quot;nested&quot;', false);
    }

    public function test_nonexistent_or_unknown_source_detail_returns_not_found(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/audit-logs/unknown/1')->assertNotFound();
        $this->actingAs($admin)->get('/admin/audit-logs/audit_logs/999999')->assertNotFound();
    }

    public function test_source_filter_and_explicit_event_sort_are_applied_before_pagination(): void
    {
        $admin = $this->admin();

        for ($index = 1; $index <= 20; $index++) {
            DB::table('audit_logs')->insert([
                'event' => 'event-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'context' => '{}',
                'created_at' => '2026-04-26 10:00:00',
            ]);
        }
        DB::table('audit_logs')->insert(['event' => 'aaa-first', 'context' => '{}', 'created_at' => '2026-04-26 09:00:00']);
        DB::table('audit_events')->insert([
            'id' => 'audit-event-filtered-out', 'bounded_context' => 'audit', 'aggregate_type' => 'test',
            'aggregate_id' => 'test-1', 'event_name' => '000-v2', 'actor_id' => null, 'actor_role' => null,
            'reason' => null, 'source_channel' => 'test', 'request_id' => null, 'correlation_id' => null,
            'occurred_at' => '2026-04-26 12:00:00', 'metadata_json' => null,
        ]);

        $firstPage = $this->actingAs($admin)->getJson(route('admin.audit-logs.table', [
            'source' => 'audit_logs', 'sort_by' => 'event', 'sort_dir' => 'asc',
        ]));
        $firstPage->assertOk()->assertJsonPath('data.rows.0.event', 'aaa-first');
        $firstPage->assertJsonPath('data.meta.total', 21);
        $firstPage->assertJsonMissing(['id' => 'audit-event-filtered-out']);

        $secondPage = $this->actingAs($admin)->getJson(route('admin.audit-logs.table', [
            'source' => 'audit_logs', 'sort_by' => 'event', 'sort_dir' => 'asc', 'page' => 2,
        ]));
        $secondPage->assertOk()->assertJsonCount(1, 'data.rows');
    }

    public function test_an_older_version_remains_linked_after_fifty_edits_and_a_mismatched_revision_never_opens_another_note(): void
    {
        $this->actingAs($this->admin());
        $this->seedNoteBase('old-note', 'Rani', date('Y-m-d'), 50000);
        $this->seedNoteBase('other-note', 'Rina', date('Y-m-d'), 50000);
        $this->seedWorkItemBase('service', 'old-note', 1, WorkItem::TYPE_SERVICE_ONLY, WorkItem::STATUS_OPEN, 50000);
        $this->seedServiceDetailBase('service', 'Servis', 50000, ServiceDetail::PART_SOURCE_NONE);
        $revisions = $lines = [];
        for ($number = 1; $number <= 51; $number++) {
            $revisions[] = [
                'id' => 'rev-'.$number, 'note_root_id' => 'old-note', 'revision_number' => $number,
                'parent_revision_id' => $number > 1 ? 'rev-'.($number - 1) : null,
                'customer_name' => $number === 1 ? '<Rani>' : 'Rani', 'transaction_date' => date('Y-m-d'),
                'grand_total_rupiah' => $number === 1 ? 100000 : 50000,
                'line_count' => $number === 1 ? 2 : 1, 'created_at' => now(),
            ];
            foreach ($number === 1 ? [1, 2] : [1] as $position) {
                $lines[] = [
                    'id' => "line-$number-$position", 'note_revision_id' => 'rev-'.$number,
                    'line_no' => $position, 'transaction_type' => WorkItem::TYPE_SERVICE_ONLY,
                    'status' => WorkItem::STATUS_OPEN, 'service_label' => 'Servis',
                    'service_price_rupiah' => 50000, 'subtotal_rupiah' => 50000, 'created_at' => now(),
                ];
            }
        }
        DB::table('note_revisions')->insert($revisions);
        DB::table('note_revision_lines')->insert($lines);
        DB::table('notes')->where('id', 'old-note')->update(['current_revision_id' => 'rev-51', 'latest_revision_number' => 51]);
        foreach (['old-note', 'other-note', 'missing'] as $id) {
            DB::table('audit_logs')->insert([
                'event' => 'revision-'.$id,
                'context' => json_encode(['note_root_id' => $id, 'revision_id' => 'rev-2'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        }

        $rows = collect($this->getJson(route('admin.audit-logs.table'))->assertOk()->json('data.rows'))->keyBy('event');
        $url = route('admin.notes.show', ['noteId' => 'old-note', 'version' => 2]).'#nota-v2';
        self::assertSame($url, $rows['revision-old-note']['note_url']);
        self::assertSame(route('admin.notes.show', ['noteId' => 'other-note']), $rows['revision-other-note']['note_url']);
        self::assertArrayNotHasKey('note_url', $rows['revision-missing']);
        $this->get(route('admin.audit-logs.index'))->assertOk()->assertSee($url);
        DB::enableQueryLog();
        $response = $this->get($url)->assertOk()->assertSee('id="nota-v1"', false)->assertSee('id="nota-v51"', false);
        $response->assertSee('Perubahan dari v1')->assertSee('&lt;Rani&gt;', false)->assertDontSee('<Rani>', false);
        $html = $response->getContent();
        self::assertSame(51, substr_count($html, 'id="nota-v'));
        self::assertSame(2, substr_count($html, 'data-change="removed"')); // Old name and one of two identical services.
        self::assertSame(1, substr_count($html, 'data-change="added"')); // New name only.
        self::assertLessThan(10, collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'note_revision_lines'))->count());
        DB::disableQueryLog();
    }

    private function admin(): User
    {
        $user = User::query()->create([
            'name' => 'Audit Admin',
            'email' => 'admin-audit-table-detail@example.test',
            'password' => 'password123',
        ]);

        DB::table('actor_accesses')->insert([
            'actor_id' => (string) $user->getAuthIdentifier(),
            'role' => 'admin',
        ]);

        return $user;
    }
}
