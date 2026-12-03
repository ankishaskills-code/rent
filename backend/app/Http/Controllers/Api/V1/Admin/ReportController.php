<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\Property;
use App\Models\Report;
use App\Models\RoommateProfile;
use App\Models\User;
use App\Services\Admin\AccountService;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Reports & complaints (reports.view / reports.resolve). */
class ReportController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['open', 'reviewing', 'resolved', 'dismissed'])],
            'type' => ['nullable', Rule::in(['property', 'user', 'roommate_profile', 'message'])]]);
        $types = ['property' => Property::class, 'user' => User::class, 'roommate_profile' => RoommateProfile::class, 'message' => Message::class];
        $page = Report::with('reporter:id,name')->where('status', $f['status'] ?? 'open')
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('reportable_type', (new $types[$t])->getMorphClass()))
            ->oldest()->paginate(30);

        return response()->json(['data' => $page->getCollection()->map(fn ($r) => $this->present($r))->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** GET /admin/reports/{report} — includes the reported content (a reported message is visible to moderators). */
    public function show(Report $report): JsonResponse
    {
        $report->load('reporter:id,name');
        $target = $report->reportable_type::withoutGlobalScopes()->find($report->reportable_id);
        $summary = match (true) {
            $target instanceof Property => ['id' => $target->public_id, 'title' => $target->title, 'status' => $target->status, 'owner_id' => $target->user_id],
            $target instanceof User => ['id' => $target->id, 'name' => $target->name, 'status' => $target->status],
            $target instanceof RoommateProfile => ['id' => $target->id, 'display_name' => $target->display_name, 'intro' => $target->intro, 'status' => $target->status, 'user_id' => $target->user_id],
            $target instanceof Message => ['id' => $target->id, 'body' => $target->body, 'sender_id' => $target->sender_id, 'sent_at' => $target->created_at],
            default => null,
        };
        if ($target instanceof Message) {
            AuditLogger::log('report.message_viewed', $report);
        }
        $sameTarget = Report::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)->count();

        return response()->json(['data' => $this->present($report) + ['target' => $summary, 'reports_on_same_target' => $sameTarget]]);
    }

    /**
     * POST /admin/reports/{report}/resolve — { status: resolved|dismissed, resolution, action?: none|suspend_listing|suspend_user|hide_roommate_profile|delete_message }
     * Resolves every open report on the same target at once.
     */
    public function resolve(Request $request, Report $report): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed'])],
            'resolution' => ['required', 'string', 'min:3', 'max:1000'],
            'action' => ['nullable', Rule::in(['none', 'suspend_listing', 'suspend_user', 'hide_roommate_profile', 'delete_message'])],
        ]);
        abort_if(in_array($report->status, ['resolved', 'dismissed'], true), 409, 'Report already closed.');
        $admin = $request->user();
        $action = $data['action'] ?? 'none';
        $target = $report->reportable_type::withoutGlobalScopes()->find($report->reportable_id);

        DB::transaction(function () use ($report, $data, $action, $target, $admin) {
            match ($action) {
                'suspend_listing' => $target instanceof Property
                    ? $target->forceFill(['status' => Property::SUSPENDED, 'suspension_reason' => $data['resolution']])->save()
                    : abort(422, 'This action needs a reported listing.'),
                'suspend_user' => $this->accounts->suspend(match (true) {
                    $target instanceof User => $target,
                    $target instanceof Property => $target->owner,
                    $target instanceof RoommateProfile => $target->user,
                    $target instanceof Message => $target->sender,
                    default => abort(422),
                }, $admin, $data['resolution']),
                'hide_roommate_profile' => $target instanceof RoommateProfile
                    ? $target->forceFill(['status' => 'suspended', 'moderation_reason' => $data['resolution']])->save()
                    : abort(422, 'This action needs a reported roommate profile.'),
                'delete_message' => $target instanceof Message ? $target->delete() : abort(422, 'This action needs a reported message.'),
                default => null,
            };

            Report::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)
                ->whereIn('status', ['open', 'reviewing'])
                ->update(['status' => $data['status'], 'resolution' => $data['resolution'], 'handled_by' => $admin->id, 'handled_at' => now()]);
            AuditLogger::log('report.'.$data['status'], $report, null, ['action' => $action, 'resolution' => $data['resolution']]);
        });

        return response()->json(['data' => $this->present($report->fresh('reporter:id,name'))]);
    }

    private function present(Report $r): array
    {
        return ['id' => $r->id, 'type' => class_basename($r->reportable_type), 'target_id' => $r->reportable_id, 'reason' => $r->reason,
            'details' => $r->details, 'status' => $r->status, 'resolution' => $r->resolution, 'reporter' => $r->reporter?->only(['id', 'name']),
            'handled_at' => $r->handled_at, 'created_at' => $r->created_at];
    }
}
