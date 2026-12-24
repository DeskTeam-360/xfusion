<?php

namespace App\Http\Controllers\Api;

use App\Support\WpAdmin;
use App\Http\Controllers\Controller;
use App\Models\CompanyEmployee;
use App\Models\CompanyGroup;
use App\Models\CompanyGroupDetail;
use App\Models\CourseScoringGroup;
use App\Models\OneOnOne;
use App\Models\OneOnOneAiBrief;
use App\Models\OneOnOneAiSynthesis;
use App\Models\OneOnOneCommitment;
use App\Models\OneOnOneConversation;
use App\Models\OneOnOneNote;
use App\Models\OneOnOnePreparation;
use App\Models\User;
use App\Models\WpGfEntry;
use App\Models\WpGfEntryMeta;
use App\Services\MeetingBriefFromEvidenceService;
use App\Services\MeetingSynthesisFromContextService;
use App\Services\OneOnOneAiService;
use App\Services\OneOnOneCompanyGroupSyncService;
use App\Services\OneOnOneWizardDraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Bridge for the WordPress [fusion_one_on_one] shortcode. All preparation /
 * reveal logic lives here (not in the WP plugin) so the privacy rule —
 * "neither side sees the other's preparation before the meeting starts" —
 * is enforced server-side, not just hidden in the UI.
 */
class OneOnOneController extends Controller
{
    public function __construct(
        private readonly OneOnOneCompanyGroupSyncService $companyGroupSync,
    ) {}

    /**
     * Convert empty strings to null so nullable validation rules accept cleared fields.
     *
     * @return array<string, mixed>
     */
    private function normalizeCommitmentPayload(Request $request): array
    {
        $data = $request->all();

        foreach (['description', 'behavioral_driver', 'success_indicator', 'due_date', 'owner_user_id'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        $request->merge($data);

        return $data;
    }

    /**
     * Ensure JSON request body is merged into input (needed for POST/PATCH updates).
     */
    private function mergeJsonPayload(Request $request): void
    {
        if ($request->isJson()) {
            $request->merge($request->json()->all());
        }
    }

    /**
     * Merge request fields + description JSON so driver/indicator always persist.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function syncCommitmentMeta(array $data): array
    {
        $meta = [];

        if (! empty($data['description']) && is_string($data['description'])) {
            $decoded = json_decode($data['description'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        foreach (['priority', 'status', 'behavioral_driver', 'success_indicator'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $meta[$field] = $data[$field];
            }
        }

        if ($meta !== []) {
            $data['description'] = json_encode($meta, JSON_UNESCAPED_UNICODE);
            foreach (['priority', 'status', 'behavioral_driver', 'success_indicator'] as $field) {
                if (array_key_exists($field, $meta) && $meta[$field] !== '') {
                    $data[$field] = $meta[$field];
                }
            }
        }

        return $data;
    }

    /** Pairs derived from Company Group membership (leader ↔ member). */
    public function pairsForUser(Request $request)
    {
        $userId = (int) $request->query('user_id');
        if ($userId < 1) {
            return response()->json(['success' => false, 'message' => 'user_id is required'], 422);
        }

        $this->companyGroupSync->syncAllFromCompanyGroups();

        $pairs = OneOnOne::query()
            ->where('status', OneOnOne::STATUS_ACTIVE)
            ->where(function ($q) use ($userId) {
                $q->where('leader_user_id', $userId)->orWhere('employee_user_id', $userId);
            })
            ->with(['leader:ID,display_name,user_nicename', 'employee:ID,display_name,user_nicename'])
            ->get();

        return response()->json([
            'success' => true,
            'data' => $pairs->map(fn (OneOnOne $p) => [
                'id' => $p->id,
                'role' => $p->leader_user_id === $userId ? 'leader' : 'employee',
                'leader' => $p->leader ? ['id' => $p->leader->ID, 'name' => $p->leader->display_name ?: $p->leader->user_nicename] : null,
                'employee' => $p->employee ? ['id' => $p->employee->ID, 'name' => $p->employee->display_name ?: $p->employee->user_nicename] : null,
            ]),
        ]);
    }

    /**
     * @return list<int>
     */
    private function teamMemberUserIdsForLeader(int $leaderUserId): array
    {
        return $this->companyGroupSync->teamMemberUserIdsForLeader($leaderUserId);
    }

    private function canLeaderScheduleFor(int $leaderUserId, int $employeeUserId): bool
    {
        if ($leaderUserId < 1 || $employeeUserId < 1 || $leaderUserId === $employeeUserId) {
            return false;
        }

        return in_array($employeeUserId, $this->teamMemberUserIdsForLeader($leaderUserId), true);
    }

    private function resolveCompanyIdForPair(int $leaderUserId, int $employeeUserId): int
    {
        $existing = OneOnOne::query()
            ->where('leader_user_id', $leaderUserId)
            ->where('employee_user_id', $employeeUserId)
            ->value('company_id');

        if ($existing) {
            return (int) $existing;
        }

        $leaderCompanies = CompanyEmployee::query()
            ->where('user_id', $leaderUserId)
            ->pluck('company_id')
            ->map(fn ($id) => (int) $id);

        if ($leaderCompanies->isNotEmpty()) {
            $shared = CompanyEmployee::query()
                ->where('user_id', $employeeUserId)
                ->whereIn('company_id', $leaderCompanies)
                ->value('company_id');

            if ($shared) {
                return (int) $shared;
            }

            return (int) $leaderCompanies->first();
        }

        return 0;
    }

    /** Leader roster from Company Groups — members with synced pair ids. */
    public function leaderTeam(Request $request)
    {
        $leaderUserId = (int) $request->query('user_id');
        if ($leaderUserId < 1) {
            return response()->json(['success' => false, 'message' => 'user_id is required'], 422);
        }

        $this->companyGroupSync->syncAllFromCompanyGroups();

        $memberIds = $this->teamMemberUserIdsForLeader($leaderUserId);
        if ($memberIds === []) {
            return response()->json(['success' => true, 'data' => ['is_leader' => false, 'leader' => null, 'members' => []]]);
        }

        $leader = User::query()->find($leaderUserId, ['ID', 'display_name', 'user_nicename']);
        $employees = User::query()
            ->whereIn('ID', $memberIds)
            ->orderBy('display_name')
            ->get(['ID', 'display_name', 'user_nicename']);

        $pairs = OneOnOne::query()
            ->where('leader_user_id', $leaderUserId)
            ->whereIn('employee_user_id', $memberIds)
            ->where('status', OneOnOne::STATUS_ACTIVE)
            ->get(['id', 'employee_user_id'])
            ->keyBy('employee_user_id');

        return response()->json([
            'success' => true,
            'data' => [
                'is_leader' => true,
                'leader' => $leader ? [
                    'id' => (int) $leader->ID,
                    'name' => $leader->display_name ?: $leader->user_nicename,
                ] : null,
                'members' => $employees->map(fn (User $u) => [
                    'employee' => [
                        'id' => (int) $u->ID,
                        'name' => $u->display_name ?: $u->user_nicename,
                    ],
                    'pair_id' => isset($pairs[$u->ID]) ? (int) $pairs[$u->ID]->id : null,
                ])->values(),
            ],
        ]);
    }

    /** Schedule a meeting for a team member — creates the pair automatically when missing. */
    public function scheduleForEmployee(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'nullable|integer|min:1',
            'leader_user_id' => 'required|integer|min:1',
            'employee_user_id' => 'required|integer|min:1|different:leader_user_id',
            'scheduled_at' => 'required|date',
            'meeting_link' => 'nullable|url|max:500',
            'group_id' => 'nullable|integer|min:1',
        ]);

        $callerId = (int) ($data['user_id'] ?? $data['leader_user_id']);
        $leaderUserId = (int) $data['leader_user_id'];
        $employeeUserId = (int) $data['employee_user_id'];
        $groupId = isset($data['group_id']) ? (int) $data['group_id'] : 0;

        if ($groupId > 0) {
            $group = CompanyGroup::query()->with('details')->find($groupId);
            if ($group === null) {
                return response()->json(['success' => false, 'message' => 'Group not found.'], 404);
            }
            if (! \App\Support\FusionAccess::isCompanyOwnerOf($callerId, (int) $group->company_id)) {
                return response()->json(['success' => false, 'message' => 'Only the company owner can schedule a meeting.'], 403);
            }
            $leaderDetail = $group->details->firstWhere('status', CompanyGroup::STATUS_LEADER);
            $leaderUserId = $leaderDetail ? (int) $leaderDetail->user_id : 0;
            $employeeInGroup = $group->details->contains(
                fn ($detail) => (int) $detail->user_id === $employeeUserId
            );
            if ($leaderUserId < 1 || ! $employeeInGroup || $leaderUserId === $employeeUserId) {
                return response()->json(['success' => false, 'message' => 'Employee is not a member of this group.'], 403);
            }
        } else {
            return response()->json(['success' => false, 'message' => 'Only the company owner can schedule a meeting.'], 403);
        }

        $this->companyGroupSync->syncAllFromCompanyGroups();

        $companyId = $this->resolveCompanyIdForPair($leaderUserId, $employeeUserId);
        if ($companyId < 1) {
            return response()->json(['success' => false, 'message' => 'Could not resolve company for this pairing.'], 422);
        }

        $pair = OneOnOne::query()->firstOrCreate(
            [
                'leader_user_id' => $leaderUserId,
                'employee_user_id' => $employeeUserId,
            ],
            [
                'company_id' => $companyId,
                'status' => OneOnOne::STATUS_ACTIVE,
            ]
        );

        if ($pair->status !== OneOnOne::STATUS_ACTIVE) {
            $pair->update(['status' => OneOnOne::STATUS_ACTIVE, 'company_id' => $companyId]);
        }

        $conversation = $pair->conversations()->create([
            'scheduled_at' => $data['scheduled_at'],
            'meeting_link' => $data['meeting_link'] ?? null,
            'status' => OneOnOneConversation::STATUS_SCHEDULED,
        ]);

        $leader = User::query()->find($leaderUserId, ['ID', 'display_name', 'user_nicename']);
        $employee = User::query()->find($employeeUserId, ['ID', 'display_name', 'user_nicename']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $conversation->id,
                'pair_id' => $pair->id,
                'scheduled_at' => $conversation->scheduled_at,
                'meeting_link' => $conversation->meeting_link,
                'status' => $conversation->status,
                'leader' => $leader ? ['id' => (int) $leader->ID, 'name' => $leader->display_name ?: $leader->user_nicename] : null,
                'employee' => $employee ? ['id' => (int) $employee->ID, 'name' => $employee->display_name ?: $employee->user_nicename] : null,
            ],
        ], 201);
    }

    /** Groups + all meetings for the meeting picker gate (supports leader and member in multiple groups). */
    public function meetingDashboard(Request $request)
    {
        $userId = (int) $request->query('user_id');
        if ($userId < 1) {
            return response()->json(['success' => false, 'message' => 'user_id is required'], 422);
        }

        $this->companyGroupSync->syncAllFromCompanyGroups();

        $user = User::query()->find($userId, ['ID', 'display_name', 'user_nicename']);

        $isViewer = WpAdmin::isAdministrator($userId);
        $canCreate = ! $isViewer && \App\Support\SubRole::of($userId) === \App\Support\SubRole::COMPANY_OWNER;
        $companyIds = \App\Support\FusionAccess::viewableCompanyIds($userId)->all();
        $groups = $canCreate
            ? $this->companyGroupSync->groupsForCompanies(
                \App\Support\FusionAccess::editableOrgCompanyIds($userId)->all()
            )
            : [];

        return response()->json([
            'success' => true,
            'is_viewer' => $isViewer || ! $canCreate,
            'can_create' => $canCreate && $groups !== [],
            'data' => [
                'user' => $user ? [
                    'id' => (int) $user->ID,
                    'name' => $user->display_name ?: $user->user_nicename,
                ] : null,
                'groups' => $groups,
                'meetings' => $this->companyGroupSync->meetingsForUser($userId, true, $companyIds),
            ],
        ]);
    }

    /**
     * Per-scoring-group status badges (label only, no gauge/needle) for the
     * employee side of this pairing. Lets the leader see where the employee
     * currently stands without leaving the 1-on-1 conversation.
     */
    public function employeeScoring(Request $request, OneOnOne $oneOnOne)
    {
        $callerId = (int) $request->query('user_id');
        if (! $this->canViewPair($callerId, $oneOnOne)) {
            return $this->notAuthorized();
        }

        $userId = $oneOnOne->employee_user_id;

        $groups = CourseScoringGroup::with('details')->get();
        $result = [];

        foreach ($groups as $group) {
            $details = $group->details->filter(
                fn ($d) => (int) $d->form_id > 0 && (int) $d->field_id > 0 && (float) ($d->weight ?? 1.0) > 0
            );

            if ($details->isEmpty()) {
                continue;
            }

            $formIds = $details->pluck('form_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            $latestEntryByForm = [];
            WpGfEntry::query()
                ->whereIn('form_id', $formIds)
                ->where('created_by', $userId)
                ->whereIn('status', ['active', 'Active', 'ACTIVE'])
                ->select(['id', 'form_id'])
                ->orderByDesc('id')
                ->get()
                ->each(function ($e) use (&$latestEntryByForm) {
                    $fid = (int) $e->form_id;
                    if (! isset($latestEntryByForm[$fid])) {
                        $latestEntryByForm[$fid] = (int) $e->id;
                    }
                });

            $entryIds = array_values($latestEntryByForm);
            $valueMap = [];
            if ($entryIds !== []) {
                WpGfEntryMeta::query()
                    ->whereIn('entry_id', $entryIds)
                    ->get(['entry_id', 'meta_key', 'meta_value'])
                    ->each(function ($m) use (&$valueMap) {
                        $k = explode('.', (string) $m->meta_key)[0];
                        $valueMap[(int) $m->entry_id][$k] = (string) $m->meta_value;
                    });
            }

            $weightedSum = 0.0;
            $weightTotal = 0.0;
            foreach ($details as $d) {
                $fid      = (int) $d->form_id;
                $fieldKey = (string) (int) $d->field_id;
                $weight   = (float) ($d->weight ?? 1.0);

                $entryId = $latestEntryByForm[$fid] ?? null;
                if ($entryId === null) {
                    continue;
                }

                $num = $this->parseScaleScore($valueMap[$entryId][$fieldKey] ?? null);
                if ($num === null) {
                    continue;
                }

                $weightedSum += $num * $weight;
                $weightTotal += $weight;
            }

            $avg  = $weightTotal > 0 ? round($weightedSum / $weightTotal, 2) : null;
            $zone = $this->scoringZoneMeta($avg);

            $result[] = [
                'title'      => (string) $group->title,
                'average'    => $avg,
                'zone_label' => $zone['label'],
                'zone_color' => $zone['color'],
            ];
        }

        return response()->json(['success' => true, 'data' => $result]);
    }

    /** @return array{color: string, label: string} */
    private function scoringZoneMeta(?float $v): array
    {
        if ($v === null) {
            return ['color' => '#6b7280', 'label' => 'No data'];
        }
        if ($v < 3.0) {
            return ['color' => '#dc2626', 'label' => 'Needs improvement'];
        }
        if ($v < 4.5) {
            return ['color' => '#ca8a04', 'label' => 'Progressing'];
        }

        return ['color' => '#16a34a', 'label' => 'Excellent'];
    }

    private function parseScaleScore(?string $raw): ?float
    {
        if ($raw === null) {
            return null;
        }
        $s = trim($raw);
        if ($s === '' || $s === '-') {
            return null;
        }
        $s = str_replace(',', '.', $s);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return null;
        }
        $num = (float) $s;
        if ($num < 1.0 || $num > 5.0 || abs($num - round($num)) > 0.00001) {
            return null;
        }

        return $num;
    }

    public function conversations(Request $request, OneOnOne $oneOnOne)
    {
        $callerId = (int) $request->query('user_id');
        if (! $this->canViewPair($callerId, $oneOnOne)) {
            return $this->notAuthorized();
        }

        return response()->json([
            'success' => true,
            'data' => $oneOnOne->conversations()->get(['id', 'scheduled_at', 'held_at', 'meeting_link', 'status']),
        ]);
    }

    public function scheduleConversation(Request $request, OneOnOne $oneOnOne)
    {
        $data = $request->validate([
            'user_id' => 'required|integer|min:1',
            'scheduled_at' => 'required|date',
            'meeting_link' => 'nullable|url|max:500',
        ]);

        $callerId = (int) $data['user_id'];
        if (! \App\Support\FusionAccess::isCompanyOwnerOf($callerId, (int) $oneOnOne->company_id)) {
            return response()->json(['success' => false, 'message' => 'Only the company owner can schedule this meeting.'], 403);
        }

        $conversation = $oneOnOne->conversations()->create([
            'scheduled_at' => $data['scheduled_at'],
            'meeting_link' => $data['meeting_link'] ?? null,
            'status' => OneOnOneConversation::STATUS_SCHEDULED,
        ]);

        return response()->json(['success' => true, 'data' => $conversation], 201);
    }

    /**
     * Submit private preparation (employee or leader). Always hidden
     * (is_revealed=false) until reveal() is called.
     */
    public function submitPreparation(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);

        $data = $request->validate([
            'author_role' => 'required|in:employee,leader',
            'author_user_id' => 'nullable|integer|min:1',
            'content' => 'nullable|string',
            'values' => 'nullable|array',
        ]);

        $pair = $conversation->oneOnOne;
        if ($pair === null) {
            return response()->json(['success' => false, 'message' => 'Pairing not found.'], 404);
        }

        $role = $data['author_role'];
        $callerId = (int) ($data['author_user_id'] ?? 0);
        $expectedId = $role === OneOnOnePreparation::ROLE_LEADER
            ? (int) $pair->leader_user_id
            : (int) $pair->employee_user_id;

        // The caller must actually be the leader/employee of this pairing
        // matching the role they're claiming to submit as — otherwise
        // anyone could inject preparation content as the other party.
        if ($callerId < 1 || $callerId !== $expectedId) {
            return $this->notAuthorized();
        }

        $authorUserId = $expectedId;

        $draft = app(OneOnOneWizardDraftService::class);
        if (isset($data['values']) && is_array($data['values'])) {
            $content = $draft->encodePrepValues($data['values']);
        } else {
            $content = (string) ($data['content'] ?? '');
        }

        if (trim($content) === '' || $content === '[]' || $content === '{}') {
            return response()->json(['success' => false, 'message' => 'Preparation content is required.'], 422);
        }

        $prep = OneOnOnePreparation::updateOrCreate(
            ['conversation_id' => $conversation->id, 'author_role' => $role],
            [
                'author_user_id' => $authorUserId,
                'content' => $content,
            ]
        );

        return response()->json(['success' => true, 'data' => ['id' => $prep->id, 'is_revealed' => $prep->is_revealed]]);
    }

    /** Wizard — load Steps 3–4 draft (preparation + conversation notes) from Laravel. */
    public function getWizardDraft(Request $request, OneOnOneConversation $conversation)
    {
        $scope = (string) $request->query('scope', 'wizard');
        $access = $this->wizardDraftAccess($request, $conversation, $scope, forRead: true);
        if ($access instanceof \Illuminate\Http\JsonResponse) {
            return $access;
        }

        $payload = app(OneOnOneWizardDraftService::class)->draftPayload(
            $conversation,
            $access['roles'],
            $access['user_id'],
            $access['notes_scope'] ?? 'own'
        );

        // Authoritative role for THIS conversation's pairing - derived here,
        // not client-side. The wizard's own client-side resolver scans every
        // pair the user belongs to and takes the first one whose conversation
        // list happens to include this conversation_id; if the user is in
        // multiple pairs (e.g. leader in one, employee in another), that scan
        // can settle on the wrong pair and hand back the wrong role, locking
        // the wizard's Preparation/Commitments sections backwards.
        $pair = $conversation->oneOnOne;
        $yourRole = null;
        if ($pair !== null) {
            if ((int) $pair->leader_user_id === $access['user_id']) {
                $yourRole = 'leader';
            } elseif ((int) $pair->employee_user_id === $access['user_id']) {
                $yourRole = 'employee';
            } else {
                $yourRole = 'viewer';
            }
        }

        $nextConversation = null;
        if ($pair !== null) {
            $afterDate = $conversation->scheduled_at ?? $conversation->held_at ?? now();
            $next = $pair->conversations()
                ->where('id', '!=', $conversation->id)
                ->whereNotIn('status', [OneOnOneConversation::STATUS_CANCELLED])
                ->where(function ($q) use ($afterDate) {
                    $q->where('scheduled_at', '>', $afterDate)
                        ->orWhere('held_at', '>', $afterDate);
                })
                ->orderBy('scheduled_at')
                ->first(['id', 'scheduled_at']);

            if ($next !== null) {
                $nextConversation = [
                    'id' => $next->id,
                    'scheduled_at' => $next->scheduled_at?->toIso8601String(),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => array_merge($payload, [
                'conversation_id' => $conversation->id,
                'your_role' => $yourRole,
                'last_step' => $conversation->last_step,
                'next_conversation' => $nextConversation,
            ]),
        ]);
    }

    private const WIZARD_STEP_KEYS = ['evidence', 'brief', 'preparation', 'conversation', 'commitments', 'synthesis'];

    /**
     * Wizard — persist the furthest step this conversation's wizard has
     * unlocked, so reopening resumes there instead of always starting over
     * at Step 1. Only ever moves forward — a lower/earlier step is ignored
     * so one participant browsing back doesn't regress the other's resume
     * point.
     */
    public function saveWizardStep(Request $request, OneOnOneConversation $conversation)
    {
        $access = $this->wizardDraftAccess($request, $conversation, 'wizard');
        if ($access instanceof \Illuminate\Http\JsonResponse) {
            return $access;
        }
        if (! empty($access['read_only'])) {
            return $this->notAuthorized();
        }

        $step = (string) $request->input('step', '');
        if (! in_array($step, self::WIZARD_STEP_KEYS, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid step.'], 422);
        }

        $currentIndex = array_search($conversation->last_step, self::WIZARD_STEP_KEYS, true);
        $newIndex = array_search($step, self::WIZARD_STEP_KEYS, true);

        if ($currentIndex === false || $newIndex > $currentIndex) {
            $conversation->update(['last_step' => $step]);
        }

        return response()->json(['success' => true, 'data' => ['last_step' => $conversation->last_step]]);
    }

    /** Wizard — save preparation for one or both roles (slug => value maps). */
    public function saveWizardPreparation(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);

        $access = $this->wizardDraftAccess($request, $conversation, 'wizard');
        if ($access instanceof \Illuminate\Http\JsonResponse) {
            return $access;
        }
        if (! empty($access['read_only'])) {
            return $this->notAuthorized();
        }

        $data = $request->validate([
            'employee' => 'nullable|array',
            'leader' => 'nullable|array',
        ]);

        $pair = $conversation->oneOnOne;
        if ($pair === null) {
            return response()->json(['success' => false, 'message' => 'Pairing not found.'], 404);
        }

        $draft = app(OneOnOneWizardDraftService::class);
        $saved = [];

        foreach (['employee' => $data['employee'] ?? null, 'leader' => $data['leader'] ?? null] as $role => $values) {
            if (! is_array($values) || $values === []) {
                continue;
            }
            if (! in_array($role, $access['roles'], true)) {
                return response()->json(['success' => false, 'message' => "Not allowed to save {$role} preparation."], 403);
            }

            $authorUserId = $role === OneOnOnePreparation::ROLE_LEADER
                ? (int) $pair->leader_user_id
                : (int) $pair->employee_user_id;

            $row = $draft->savePreparationRole($conversation, $role, $values, $authorUserId);
            $saved[] = ['role' => $role, 'id' => $row->id];
        }

        if ($saved === []) {
            return response()->json(['success' => false, 'message' => 'No preparation values received.'], 422);
        }

        return response()->json(['success' => true, 'saved' => $saved, 'saved_at' => now()->format('g:i A')]);
    }

    /** Wizard — save Step 4 conversation guide notes (section slug => text). */
    public function saveWizardConversationNotes(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);

        $access = $this->wizardDraftAccess($request, $conversation, 'wizard');
        if ($access instanceof \Illuminate\Http\JsonResponse) {
            return $access;
        }
        if (! empty($access['read_only'])) {
            return $this->notAuthorized();
        }

        $data = $request->validate([
            'values' => 'required|array',
        ]);

        app(OneOnOneWizardDraftService::class)->saveConversationNotes(
            $conversation,
            $data['values'],
            $access['user_id']
        );

        return response()->json(['success' => true, 'saved_at' => now()->format('g:i A')]);
    }

    /** Whether the current user's counterpart has submitted prep — never returns the content. */
    public function preparationStatus(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $rows = $conversation->preparations()->get(['author_role', 'is_revealed']);

        return response()->json([
            'success' => true,
            'data' => [
                'employee_submitted' => $rows->firstWhere('author_role', 'employee') !== null,
                'leader_submitted' => $rows->firstWhere('author_role', 'leader') !== null,
                'revealed' => (bool) ($rows->firstWhere('author_role', 'employee')?->is_revealed
                    ?? $rows->firstWhere('author_role', 'leader')?->is_revealed
                    ?? false),
            ],
        ]);
    }

    /** Reveal both preparations — call when the meeting actually starts. */
    public function reveal(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->input('user_id');
        $pair = $conversation->oneOnOne;
        if ($pair === null || (int) $pair->leader_user_id !== $userId) {
            return response()->json(['success' => false, 'message' => 'Only the leader can start this meeting.'], 403);
        }

        $conversation->preparations()->update([
            'is_revealed' => true,
            'revealed_at' => now(),
        ]);

        $conversation->update(['status' => OneOnOneConversation::STATUS_IN_PROGRESS]);

        $revealed = $conversation->preparations()->where('is_revealed', true)->get(['author_role', 'content']);

        return response()->json(['success' => true, 'data' => $revealed]);
    }

    public function brief(Request $request, OneOnOneConversation $conversation, OneOnOneAiService $ai)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $brief = $conversation->brief;

        if ($brief === null) {
            return response()->json(['success' => false, 'message' => 'AI Meeting Brief has not been generated yet.'], 404);
        }

        return response()->json(['success' => true, 'data' => $brief->brief]);
    }

    /** List all generated brief versions for a conversation (newest first). */
    public function briefHistory(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $rows = OneOnOneAiBrief::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->get(['id', 'insight_model', 'tokens_used', 'cost_usd', 'created_at']);

        $latestId = $rows->first()?->id;

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (OneOnOneAiBrief $row) => [
                'id' => (int) $row->id,
                'insight_model' => $row->insight_model,
                'tokens_used' => (int) $row->tokens_used,
                'cost_usd' => (float) $row->cost_usd,
                'created_at' => $row->created_at?->toIso8601String(),
                'is_current' => (int) $row->id === (int) $latestId,
            ])->values(),
        ]);
    }

    /** Fetch one archived brief version by id (must belong to this conversation). */
    public function showBriefVersion(Request $request, OneOnOneConversation $conversation, int $brief)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $row = OneOnOneAiBrief::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', $brief)
            ->first();

        if ($row === null) {
            return response()->json(['success' => false, 'message' => 'Brief version not found.'], 404);
        }

        $latestId = (int) OneOnOneAiBrief::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->value('id');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => (int) $row->id,
                'brief' => $row->brief,
                'is_current' => (int) $row->id === $latestId,
                'meta' => [
                    'insight_model' => $row->insight_model,
                    'tokens_used' => (int) $row->tokens_used,
                    'cost_usd' => (float) $row->cost_usd,
                    'generated_at' => $row->created_at?->toIso8601String(),
                ],
            ],
        ]);
    }

    /**
     * Generate AI Meeting Brief from Step 1 continuous evidence (all 12 sections).
     */
    public function generateBrief(
        Request $request,
        OneOnOneConversation $conversation,
        OneOnOneAiService $ai,
        MeetingBriefFromEvidenceService $composer
    ) {
        $this->mergeJsonPayload($request);

        $userId = (int) $request->input('user_id');
        if (! $this->isConversationParticipant($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $evidenceContext = $request->input('evidence_context', []);
        if (! is_array($evidenceContext)) {
            $evidenceContext = [];
        }

        $forceRefresh = $request->boolean('force_refresh', true);

        $briefModel = $ai->meetingBriefFromEvidence($conversation, $evidenceContext, $forceRefresh);

        if ($briefModel === null) {
            $composed = $composer->compose($evidenceContext);
            $briefModel = OneOnOneAiBrief::create([
                'conversation_id' => $conversation->id,
                'brief' => $composed,
                'insight_model' => 'evidence-composer',
                'tokens_used' => 0,
                'cost_usd' => 0,
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $briefModel->brief,
            'meta' => [
                'insight_model' => $briefModel->insight_model,
                'generated_at' => $briefModel->created_at?->toIso8601String(),
            ],
        ]);
    }

    /** Generate AI Meeting Synthesis from prep, notes, and commitments for this conversation. */
    public function generateSynthesis(
        Request $request,
        OneOnOneConversation $conversation,
        OneOnOneAiService $ai,
        MeetingSynthesisFromContextService $composer
    ) {
        $this->mergeJsonPayload($request);

        $userId = (int) $request->input('user_id');
        if (! $this->isConversationParticipant($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $forceRefresh = $request->boolean('force_refresh', true);

        $contextOverrides = array_filter([
            'preparations' => $request->input('preparations'),
            'notes' => $request->input('notes'),
            'commitments' => $request->input('commitments'),
        ], static fn ($value) => is_array($value) && $value !== []);

        $llmError = null;
        $synthesis = $ai->meetingSynthesis($conversation, $forceRefresh, $contextOverrides);

        if ($synthesis === null) {
            $llmError = $ai->getLastError();
            $pair = $conversation->oneOnOne;

            $preparations = $contextOverrides['preparations'] ?? (
                $pair
                    ? $conversation->preparations()->get(['author_role', 'content'])->mapWithKeys(
                        fn ($p) => [$p->author_role => $this->decodePrepContent($p->content)]
                    )->all()
                    : []
            );

            $notes = $contextOverrides['notes'] ?? $conversation->notes()->get(['section', 'note'])->map(
                fn ($n) => ['section' => $n->section, 'note' => $n->note]
            )->values()->all();

            $commitments = $contextOverrides['commitments'] ?? $conversation->commitments()->get(['title', 'description', 'owner_role', 'status'])->map(
                fn ($c) => [
                    'title' => $c->title,
                    'description' => $c->description,
                    'owner_role' => $c->owner_role,
                    'status' => $c->status,
                ]
            )->values()->all();

            $composed = $composer->compose(
                is_array($preparations) ? $preparations : [],
                is_array($notes) ? $notes : [],
                is_array($commitments) ? $commitments : [],
            );

            try {
                $synthesis = OneOnOneAiSynthesis::create([
                    'conversation_id' => $conversation->id,
                    'synthesis' => $composed,
                    'insight_model' => 'context-composer',
                    'tokens_used' => 0,
                    'cost_usd' => 0,
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to save AI Meeting Synthesis: '.$e->getMessage(),
                    'llm_error' => $llmError,
                ], 500);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $synthesis->synthesis,
            'meta' => [
                'insight_model' => $synthesis->insight_model,
                'generated_at' => $synthesis->created_at?->toIso8601String(),
                'llm_fallback' => $llmError !== null,
                'llm_error' => $llmError,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePrepContent(mixed $content): array
    {
        return app(OneOnOneWizardDraftService::class)->decodePrepContent($content);
    }

    /**
     * @param  bool  $forRead  True only for the read path (getWizardDraft). Write paths
     *                         (saveWizardPreparation, saveWizardConversationNotes) must never
     *                         pass true — a party can always see their own submission, but
     *                         should only be allowed to see (not edit) the other party's
     *                         preparation once it's revealed (status=in_progress or later).
     * @return array{user_id: int, roles: list<string>, is_admin: bool, notes_scope?: string}|\Illuminate\Http\JsonResponse
     */
    private function wizardDraftAccess(Request $request, OneOnOneConversation $conversation, string $scope = 'wizard', bool $forRead = false): array|\Illuminate\Http\JsonResponse
    {
        $this->mergeJsonPayload($request);

        $userId = (int) ($request->input('user_id') ?? $request->query('user_id'));
        if ($userId < 1) {
            return response()->json(['success' => false, 'message' => 'user_id is required.'], 422);
        }

        // Server-verified: a client-sent flag is never trusted for this.
        $isAdmin = WpAdmin::isAdministrator($userId);
        $pair = $conversation->oneOnOne;
        if ($pair === null) {
            return response()->json(['success' => false, 'message' => 'Pairing not found.'], 404);
        }

        $isParticipant = (int) $pair->leader_user_id === $userId || (int) $pair->employee_user_id === $userId;
        $isCompanyViewer = ! $isParticipant && \App\Support\FusionAccess::canViewCompany($userId, (int) $pair->company_id);

        if ($scope === 'evidence') {
            if (! $isParticipant && ! $isAdmin && ! $isCompanyViewer) {
                return response()->json(['success' => false, 'message' => 'Not authorized for this conversation.'], 403);
            }

            $revealed = $conversation->preparations()->where('is_revealed', true)->exists();
            $completed = $conversation->status === OneOnOneConversation::STATUS_COMPLETED;

            if (! $isParticipant) {
                // Outside the pair: no raw preparation, read-only.
                return ['user_id' => $userId, 'roles' => [], 'is_admin' => true, 'read_only' => true, 'notes_scope' => ($revealed || $completed) ? 'all' : 'own'];
            }

            if (! $revealed && ! $completed) {
                return ['user_id' => $userId, 'roles' => [], 'is_admin' => false, 'notes_scope' => 'own'];
            }

            return [
                'user_id' => $userId,
                'roles' => OneOnOnePreparation::validRoles(),
                'is_admin' => false,
                'notes_scope' => 'all',
            ];
        }

        // The admin bypass is for a genuine third-party platform admin
        // auditing a conversation they're not part of. A WP-admin-capable
        // account that IS one of the two participants (common on sandbox/
        // test accounts) must still be bound by its own leader/employee
        // preparation privacy below — otherwise an admin leader/employee
        // would see the other side's private answers, which is exactly the
        // leak this endpoint exists to prevent.
        if (($isAdmin || $isCompanyViewer) && ! $isParticipant) {
            $revealed = $conversation->preparations()->where('is_revealed', true)->exists();
            $completed = $conversation->status === OneOnOneConversation::STATUS_COMPLETED;

            // Read-only, and never the raw preparation of either side.
            return ['user_id' => $userId, 'roles' => [], 'is_admin' => true, 'read_only' => true, 'notes_scope' => ($revealed || $completed) ? 'all' : 'own'];
        }

        // Preparation content is never shared between the two parties, even
        // after the meeting starts or completes — each side only ever sees
        // its own answers here; the counterpart only gets a submitted/
        // not-submitted flag via preparationStatus(), never the content.
        // Conversation notes (Step 4) are a separate, intentionally shared
        // record: once the meeting is under way or finished, both sides can
        // read each other's notes, so notes_scope opens up independently of
        // the (now permanent) preparation-role restriction below.
        $notesScope = 'own';
        if ($forRead && $scope === 'wizard' && $isParticipant) {
            $revealed = $conversation->preparations()->where('is_revealed', true)->exists();
            $completed = $conversation->status === OneOnOneConversation::STATUS_COMPLETED;

            if ($revealed || $completed) {
                $notesScope = 'all';
            }
        }

        if ((int) $pair->leader_user_id === $userId) {
            return ['user_id' => $userId, 'roles' => [OneOnOnePreparation::ROLE_LEADER], 'is_admin' => false, 'notes_scope' => $notesScope];
        }

        if ((int) $pair->employee_user_id === $userId) {
            return ['user_id' => $userId, 'roles' => [OneOnOnePreparation::ROLE_EMPLOYEE], 'is_admin' => false, 'notes_scope' => $notesScope];
        }

        return response()->json(['success' => false, 'message' => 'Not authorized for this conversation.'], 403);
    }

    public function synthesis(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $synthesis = $conversation->synthesis;

        if ($synthesis === null) {
            return response()->json(['success' => false, 'message' => 'AI Meeting Synthesis has not been generated yet.'], 404);
        }

        return response()->json(['success' => true, 'data' => $synthesis->synthesis]);
    }

    /** List all generated synthesis versions for a conversation (newest first). */
    public function synthesisHistory(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $rows = OneOnOneAiSynthesis::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->get(['id', 'insight_model', 'tokens_used', 'cost_usd', 'created_at']);

        $latestId = $rows->first()?->id;

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (OneOnOneAiSynthesis $row) => [
                'id' => (int) $row->id,
                'insight_model' => $row->insight_model,
                'tokens_used' => (int) $row->tokens_used,
                'cost_usd' => (float) $row->cost_usd,
                'created_at' => $row->created_at?->toIso8601String(),
                'is_current' => (int) $row->id === (int) $latestId,
            ])->values(),
        ]);
    }

    /** Fetch one archived synthesis version by id (must belong to this conversation). */
    public function showSynthesisVersion(Request $request, OneOnOneConversation $conversation, int $synthesis)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $row = OneOnOneAiSynthesis::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', $synthesis)
            ->first();

        if ($row === null) {
            return response()->json(['success' => false, 'message' => 'Synthesis version not found.'], 404);
        }

        $latestId = (int) OneOnOneAiSynthesis::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->value('id');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => (int) $row->id,
                'synthesis' => $row->synthesis,
                'is_current' => (int) $row->id === $latestId,
                'meta' => [
                    'insight_model' => $row->insight_model,
                    'tokens_used' => (int) $row->tokens_used,
                    'cost_usd' => (float) $row->cost_usd,
                    'generated_at' => $row->created_at?->toIso8601String(),
                ],
            ],
        ]);
    }

    /** Fetch the calling user's own preparation (never the other party's). */
    public function myPreparation(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        $prep = $conversation->preparations()->where('author_user_id', $userId)->first(['author_role', 'content', 'is_revealed']);

        return response()->json([
            'success' => true,
            'data' => $prep ? ['content' => $prep->content, 'author_role' => $prep->author_role, 'is_revealed' => (bool) $prep->is_revealed] : null,
        ]);
    }

    /** Fetch all notes for a conversation. */
    public function getNotes(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        // Notes are private to their author until the meeting starts; an
        // administrator viewing from outside the pair only sees them after that.
        if (! $this->isConversationParticipant($userId, $conversation)
            && $conversation->status !== OneOnOneConversation::STATUS_COMPLETED
            && ! $conversation->preparations()->where('is_revealed', true)->exists()) {
            return response()->json(['success' => true, 'data' => []]);
        }

        return response()->json([
            'success' => true,
            'data' => $conversation->notes()->orderBy('id')->get(['id', 'section', 'note', 'created_by', 'created_at']),
        ]);
    }

    /** Fetch all commitments for a conversation. */
    /**
     * Step 5 "Shared Commitments" rows — this meeting's own commitments plus
     * any still-open/in_progress commitment carried forward from an earlier
     * meeting of the same pair, so they can be updated here instead of
     * silently going stale.
     */
    public function getCommitments(Request $request, OneOnOneConversation $conversation)
    {
        $userId = (int) $request->query('user_id');
        if (! $this->canViewConversation($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $fields = [
            'id', 'conversation_id', 'title', 'description', 'priority', 'behavioral_driver',
            'success_indicator', 'owner_role', 'owner_user_id', 'status', 'due_date',
        ];

        $row = fn (OneOnOneCommitment $c, bool $carried, ?string $carriedFromDate) => array_merge(
            $c->only($fields),
            ['is_carried' => $carried, 'carried_from_date' => $carriedFromDate]
        );

        $own = $conversation->commitments()->orderBy('id')->get($fields)
            ->map(fn (OneOnOneCommitment $c) => $row($c, false, null));

        $oneOnOneId = (int) $conversation->one_on_one_id;

        $carried = OneOnOneCommitment::query()
            ->whereIn('status', [OneOnOneCommitment::STATUS_OPEN, OneOnOneCommitment::STATUS_IN_PROGRESS])
            ->whereHas('conversation', fn ($q) => $q->where('one_on_one_id', $oneOnOneId)->where('id', '!=', $conversation->id))
            ->with('conversation:id,scheduled_at,held_at')
            ->orderBy('id')
            ->get($fields)
            ->map(fn (OneOnOneCommitment $c) => $row($c, true, ($c->conversation?->held_at ?? $c->conversation?->scheduled_at)?->toDateString()));

        return response()->json([
            'success' => true,
            'data' => $carried->concat($own)->values(),
        ]);
    }

    public function storeNote(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);

        $data = $request->validate([
            'user_id' => 'required|integer|min:1',
            'section' => 'required|string|max:60',
            'note' => 'required|string',
            'created_by' => 'required|integer|min:1',
        ]);

        if (! $this->isConversationParticipant((int) $data['user_id'], $conversation)
            || (int) $data['created_by'] !== (int) $data['user_id']) {
            return $this->notAuthorized();
        }

        unset($data['user_id']);

        $note = OneOnOneNote::create([
            'conversation_id' => $conversation->id,
            ...$data,
        ]);

        return response()->json(['success' => true, 'data' => $note], 201);
    }

    public function storeCommitment(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);
        $this->normalizeCommitmentPayload($request);

        $userId = (int) $request->input('user_id');
        if (! $this->isConversationParticipant($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'nullable|in:high,medium,low',
            'status' => 'nullable|in:open,in_progress,done',
            'behavioral_driver' => 'nullable|in:get_real,fill_buckets,be_intentional,foster_grit,drive_growth',
            'success_indicator' => 'nullable|string',
            'owner_role' => 'required|in:employee,leader,shared',
            'owner_user_id' => 'nullable|integer|min:1',
            'due_date' => 'nullable|date',
        ]);

        $data = $this->syncCommitmentMeta($data);

        $commitment = OneOnOneCommitment::create([
            'conversation_id' => $conversation->id,
            ...$data,
            'status' => $data['status'] ?? OneOnOneCommitment::STATUS_OPEN,
        ]);

        return response()->json(['success' => true, 'data' => $commitment], 201);
    }

    public function updateCommitment(Request $request, OneOnOneCommitment $commitment)
    {
        $this->mergeJsonPayload($request);
        $this->normalizeCommitmentPayload($request);

        $userId = (int) $request->input('user_id');
        $conversation = $commitment->conversation;
        if ($conversation === null || ! $this->isConversationParticipant($userId, $conversation)) {
            return $this->notAuthorized();
        }

        // A commitment carried into a later meeting (Step 5 "continuing" row) can
        // only have its status changed there — title/description/etc stay owned
        // by the meeting that created it. "from_conversation_id" is the meeting
        // the wizard is currently editing from.
        $fromConversationId = (int) $request->input('from_conversation_id', $commitment->conversation_id);
        $isCarriedHere = $fromConversationId !== (int) $commitment->conversation_id;

        if ($isCarriedHere) {
            $fromConversation = OneOnOneConversation::find($fromConversationId);
            if ($fromConversation === null
                || (int) $fromConversation->one_on_one_id !== (int) $conversation->one_on_one_id
                || ! $this->isConversationParticipant($userId, $fromConversation)) {
                return $this->notAuthorized();
            }

            $data = $request->validate([
                'status' => 'required|in:open,in_progress,done',
            ]);

            $commitment->forceFill($data);
            $commitment->save();

            return response()->json(['success' => true, 'data' => $commitment->fresh()]);
        }

        // Wizard always sends the full row — same rules as create (not "sometimes").
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'nullable|in:high,medium,low',
            'status' => 'nullable|in:open,in_progress,done',
            'behavioral_driver' => 'nullable|in:get_real,fill_buckets,be_intentional,foster_grit,drive_growth',
            'success_indicator' => 'nullable|string',
            'owner_role' => 'required|in:employee,leader,shared',
            'owner_user_id' => 'nullable|integer|min:1',
            'due_date' => 'nullable|date',
        ]);

        if ($data === []) {
            return response()->json(['success' => false, 'message' => 'No fields to update.'], 422);
        }

        $data = $this->syncCommitmentMeta($data);

        $commitment->forceFill($data);
        $commitment->save();

        return response()->json(['success' => true, 'data' => $commitment->fresh()]);
    }

    /**
     * Step 1 evidence — previous meetings + all commitments for the employee
     * in this pairing (regardless of which leader held prior meetings).
     */
    public function evidence(Request $request, OneOnOneConversation $conversation)
    {
        $conversation->loadMissing('oneOnOne.leader:ID,display_name,user_nicename');
        $oneOnOne = $conversation->oneOnOne;
        if ($oneOnOne === null) {
            return response()->json(['success' => false, 'message' => 'Pairing not found.'], 404);
        }

        $userId = (int) $request->query('user_id');
        if (! $this->canViewPair($userId, $oneOnOne)) {
            return $this->notAuthorized();
        }

        $employeeId = (int) $oneOnOne->employee_user_id;
        $companyId = (int) $oneOnOne->company_id;
        $currentId = (int) $conversation->id;

        $previousMeetings = OneOnOneConversation::query()
            ->where('id', '!=', $currentId)
            ->whereHas('oneOnOne', fn ($q) => $q->where('employee_user_id', $employeeId)->where('company_id', $companyId))
            ->with(['oneOnOne.leader:ID,display_name,user_nicename'])
            ->orderByRaw('COALESCE(held_at, scheduled_at) DESC')
            ->get()
            ->map(fn (OneOnOneConversation $c) => [
                'id' => $c->id,
                'scheduled_at' => $c->scheduled_at?->toIso8601String(),
                'held_at' => $c->held_at?->toIso8601String(),
                'status' => $c->status,
                'leader' => $c->oneOnOne?->leader ? [
                    'id' => (int) $c->oneOnOne->leader->ID,
                    'name' => $c->oneOnOne->leader->display_name ?: $c->oneOnOne->leader->user_nicename,
                ] : null,
            ])
            ->values();

        $commitments = OneOnOneCommitment::query()
            ->whereHas('conversation.oneOnOne', fn ($q) => $q->where('employee_user_id', $employeeId)->where('company_id', $companyId))
            ->with(['conversation.oneOnOne.leader:ID,display_name,user_nicename'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (OneOnOneCommitment $row) {
                $conv = $row->conversation;
                $leader = $conv?->oneOnOne?->leader;
                $meetingAt = $conv?->held_at ?? $conv?->scheduled_at;

                return [
                    'id' => $row->id,
                    'conversation_id' => $row->conversation_id,
                    'title' => $row->title,
                    'description' => $row->description,
                    'priority' => $row->priority,
                    'behavioral_driver' => $row->behavioral_driver,
                    'success_indicator' => $row->success_indicator,
                    'owner_role' => $row->owner_role,
                    'owner_user_id' => $row->owner_user_id,
                    'status' => $row->status,
                    'due_date' => $row->due_date?->format('Y-m-d'),
                    'created_at' => $row->created_at?->toIso8601String(),
                    'meeting' => [
                        'scheduled_at' => $conv?->scheduled_at?->toIso8601String(),
                        'held_at' => $conv?->held_at?->toIso8601String(),
                        'meeting_at' => $meetingAt?->toIso8601String(),
                        'status' => $conv?->status,
                        'leader_name' => $leader
                            ? ($leader->display_name ?: $leader->user_nicename)
                            : null,
                    ],
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'employee_id' => $employeeId,
                'current_conversation_id' => $currentId,
                'previous_meetings' => $previousMeetings,
                'commitments' => $commitments,
            ],
        ]);
    }

    /**
     * Step 5 "Related Employee" picker: every employee across all groups in
     * this pairing's company, so a leader commitment can reference any
     * employee in the organization, not just the one in this conversation.
     */
    public function companyEmployees(Request $request, OneOnOneConversation $conversation)
    {
        $conversation->loadMissing('oneOnOne');
        $oneOnOne = $conversation->oneOnOne;
        if ($oneOnOne === null) {
            return response()->json(['success' => false, 'message' => 'Pairing not found.'], 404);
        }

        $userId = (int) $request->query('user_id');
        if (! $this->canViewPair($userId, $oneOnOne)) {
            return $this->notAuthorized();
        }

        $group = $this->companyGroupSync->findGroupForPair((int) $oneOnOne->leader_user_id, (int) $oneOnOne->employee_user_id);
        if ($group === null) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $groupIds = CompanyGroup::query()->where('company_id', $group->company_id)->pluck('id');

        // whereHas('user') would span two DB connections (this model's
        // default `mysql` connection vs. User's Corcel `wordpress`
        // connection) and fail — eager-load then filter instead, same
        // fix as ArpController::groupMembers().
        $employees = CompanyGroupDetail::query()
            ->whereIn('company_group_id', $groupIds)
            ->with('user:ID,display_name,user_nicename')
            ->get()
            ->filter(fn (CompanyGroupDetail $d) => $d->user !== null)
            ->map(fn (CompanyGroupDetail $d) => [
                'id' => (int) $d->user_id,
                'name' => $d->user?->display_name ?: $d->user?->user_nicename,
            ])
            ->unique('id')
            ->sortBy('name')
            ->values();

        return response()->json(['success' => true, 'data' => $employees]);
    }

    /** Mark conversation held + trigger AI synthesis. */
    public function complete(Request $request, OneOnOneConversation $conversation, OneOnOneAiService $ai)
    {
        $userId = (int) $request->input('user_id');
        if (! $this->isConversationParticipant($userId, $conversation)) {
            return $this->notAuthorized();
        }

        $conversation->update([
            'status' => OneOnOneConversation::STATUS_COMPLETED,
            'held_at' => now(),
        ]);

        $synthesis = $ai->meetingSynthesis($conversation);

        return response()->json([
            'success' => true,
            'data' => [
                'conversation' => $conversation->fresh(),
                'synthesis' => $synthesis?->synthesis,
                'synthesis_available' => $synthesis !== null,
            ],
        ]);
    }

    /** Update meeting workflow status (leader or employee on the pair). */
    public function updateConversationStatus(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);

        $data = $request->validate([
            'user_id' => 'required|integer|min:1',
            'status' => 'required|in:scheduled,in_progress,completed,cancelled',
        ]);

        $userId = (int) $data['user_id'];
        $pair = $conversation->oneOnOne;
        if ($pair === null) {
            return response()->json(['success' => false, 'message' => 'Pairing not found.'], 404);
        }

        if ($pair->leader_user_id !== $userId && $pair->employee_user_id !== $userId) {
            return response()->json(['success' => false, 'message' => 'Not authorized to update this meeting.'], 403);
        }

        $status = $data['status'];

        // Only the leader may move a meeting to in_progress — that transition
        // reveals both sides' private preparation below. Letting the employee
        // trigger it would let them unilaterally see the leader's preparation
        // before the leader has actually started the meeting.
        if ($status === OneOnOneConversation::STATUS_IN_PROGRESS && (int) $pair->leader_user_id !== $userId) {
            return response()->json(['success' => false, 'message' => 'Only the leader can start this meeting.'], 403);
        }

        $updates = ['status' => $status];

        if ($status === OneOnOneConversation::STATUS_COMPLETED && $conversation->held_at === null) {
            $updates['held_at'] = now();
        }

        if ($status === OneOnOneConversation::STATUS_IN_PROGRESS) {
            $conversation->preparations()->update([
                'is_revealed' => true,
                'revealed_at' => now(),
            ]);
        }

        $conversation->update($updates);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => (int) $conversation->id,
                'status' => (string) $conversation->status,
                'held_at' => $conversation->held_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Delete a meeting and everything hanging off it. Leader-only, and never
     * a completed meeting — those feed QBR/IRR evidence and 1-on-1 history.
     */
    public function deleteConversation(Request $request, OneOnOneConversation $conversation)
    {
        $this->mergeJsonPayload($request);

        $userId = (int) $request->input('user_id');
        $pair = $conversation->oneOnOne;
        if ($pair === null || ! \App\Support\FusionAccess::isCompanyOwnerOf($userId, (int) $pair->company_id)) {
            return response()->json(['success' => false, 'message' => 'Only the company owner can delete this meeting.'], 403);
        }

        if ($conversation->status === OneOnOneConversation::STATUS_COMPLETED) {
            return response()->json(['success' => false, 'message' => 'Completed meetings cannot be deleted.'], 422);
        }

        DB::transaction(function () use ($conversation) {
            $conversation->briefs()->delete();
            $conversation->preparations()->delete();
            $conversation->notes()->delete();
            $conversation->commitments()->delete();
            $conversation->syntheses()->delete();
            $conversation->delete();
        });

        return response()->json(['success' => true]);
    }

    /**
     * Read-only access: the two participants, or a WordPress administrator
     * (verified server-side, never from a client flag). Anything that writes
     * keeps using isPairParticipant()/isConversationParticipant().
     */
    private function canViewPair(int $userId, OneOnOne $pair): bool
    {
        return $this->isPairParticipant($userId, $pair)
            || WpAdmin::isAdministrator($userId)
            || \App\Support\FusionAccess::canViewCompany($userId, (int) $pair->company_id);
    }

    private function canViewConversation(int $userId, OneOnOneConversation $conversation): bool
    {
        $pair = $conversation->oneOnOne;

        return $this->isConversationParticipant($userId, $conversation)
            || WpAdmin::isAdministrator($userId)
            || ($pair !== null && \App\Support\FusionAccess::canViewCompany($userId, (int) $pair->company_id));
    }

    private function isPairParticipant(int $userId, OneOnOne $pair): bool
    {
        return $userId >= 1
            && ((int) $pair->leader_user_id === $userId || (int) $pair->employee_user_id === $userId);
    }

    private function isConversationParticipant(int $userId, OneOnOneConversation $conversation): bool
    {
        $pair = $conversation->oneOnOne;

        return $pair !== null && $this->isPairParticipant($userId, $pair);
    }

    private function notAuthorized()
    {
        return response()->json(['success' => false, 'message' => 'Not authorized for this conversation.'], 403);
    }
}
