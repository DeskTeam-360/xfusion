<?php

namespace App\Livewire;

use App\Models\Company;
use App\Models\CourseScoringGroup as CourseScoringGroupModel;
use App\Models\CourseScoringGroupDetail;
use App\Models\User;
use App\Models\WpGfEntry;
use App\Models\WpGfEntryMeta;
use App\Models\WpGfForm;
use App\Models\WpGfFormMeta;
use App\Models\WpPost;
use App\Models\WpPostMeta;
use Livewire\Component;

class UserDetail extends Component
{
    /** Maximum value on the group-average gauge (scale 0 → max). */
    public const SCORING_GROUP_GAUGE_MAX = 5.0;

    /**
     * Zone thresholds on the same scale as {@see SCORING_GROUP_GAUGE_MAX}.
     * Red: [0, redBelow), Yellow: [redBelow, amberBelow), Green: [amberBelow, max].
     * Matches: red ~ (1–3), yellow ~ (3–4.5), green ~ (4.5–5) with boundaries at 3 and 4.5.
     */
    public const SCORING_GAUGE_ZONE_RED_BELOW = 3.0;

    public const SCORING_GAUGE_ZONE_AMBER_BELOW = 4.5;

    public const SCORING_GAUGE_COLOR_RED = '#dc2626';

    public const SCORING_GAUGE_COLOR_AMBER = '#ca8a04';

    public const SCORING_GAUGE_COLOR_GREEN = '#16a34a';

    public const SCORING_GAUGE_COLOR_NEUTRAL = '#6b7280';

    /** WordPress user ID */
    public int $userId;

    /** @var array<string, string> */
    public array $identity = [];

    /**
     * Where this person has been: one row per stay in a company, with how many of their entries count
     * for that company (see App\Services\CompanyMembershipService). Empty until the history table exists.
     *
     * @var list<array{company: string, joined: ?string, left: ?string, counted: int}>
     */
    public array $companyHistory = [];

    /** All their active entries, and how many carry a company stamp. @var array{total: int, stamped: int} */
    public array $entryTotals = ['total' => 0, 'stamped' => 0];

    /**
     * @var list<array{course_id: int, title: string, completed: int, total: int, percent: int}>
     */
    public array $courseProgress = [];

    /**
     * @var list<array{
     *     id: int,
     *     title: string,
     *     description: string|null,
     *     average: float|null,
     *     gauge_value: float|null,
     *     gauge_needle_deg: float,
     *     gauge_needle_color: string,
     *     gauge_zone_label: string,
     *     total_fields: int,
     *     responses_answered: int,
     *     rows: list<array{form_title: string, field_label: string, value: string, numeric: float|null}>
     * }>
     */
    public array $scoringGroups = [];

    /**
     * Whose company's view this page shows: the company the person is in now by default, or one they
     * were in before (their progress and answers from their time there). Null = no company.
     */
    public ?int $viewCompanyId = null;

    /** The company the person is in now (null = none). */
    public ?int $currentCompanyId = null;

    /** Company whose entries the look-ups below read (set before each build; null = all entries). */
    private static ?int $scopeCompanyId = null;

    public function mount(int|string $user): void
    {
        $this->userId = (int) $user;

        $u = User::with('meta')->findOrFail($this->userId);

        $meta = $u->meta;

        $fn = self::metaScalar($meta, 'first_name');
        $ln = self::metaScalar($meta, 'last_name');
        $fullName = trim("$fn $ln");
        $company = '—';
        foreach ($meta->where('meta_key', '=', 'company') as $r) {
            $cid = is_object($r) ? ($r->meta_value ?? null) : ($r['meta_value'] ?? null);
            if ($cid !== null && $cid !== '') {
                $c = Company::find($cid);
                $company = $c !== null ? (string) $c->title : 'Company not found';
            }
        }

        $this->loadCompanyHistory();

        $this->identity = [
            'name' => $fullName !== '' ? $fullName : (string) ($u->display_name ?? $u->user_nicename ?? ''),
            'login' => (string) ($u->user_login ?? ''),
            'email' => (string) ($u->user_email ?? ''),
            'nicename' => (string) ($u->user_nicename ?? ''),
            'role' => self::metaScalar($meta, 'user_role') ?: '—',
            'sub_role' => \App\Support\SubRole::label(self::metaScalar($meta, \App\Support\SubRole::META_KEY)),
            'company' => $company,
        ];

        $this->currentCompanyId = \App\Services\CompanyMembershipService::currentCompanyId($this->userId);
        $this->viewCompanyId = $this->currentCompanyId;
        $this->buildForViewedCompany();
    }

    /** Show the progress and answers of another company this person was in (or the current one). */
    public function viewCompany(int $companyId): void
    {
        $known = array_map(fn ($row) => (int) ($row['company_id'] ?? 0), $this->companyHistory);
        if ($companyId === (int) $this->currentCompanyId || in_array($companyId, $known, true)) {
            $this->viewCompanyId = $companyId;
            $this->openGroups = [];
            $this->buildForViewedCompany();
        }
    }

    /** Every Livewire request: the field tables read the entries of the company being viewed. */
    public function hydrate(): void
    {
        self::$scopeCompanyId = $this->viewCompanyId;
    }

    private function buildForViewedCompany(): void
    {
        self::$scopeCompanyId = $this->viewCompanyId;
        self::$entryValueCache = [];

        // The course progress LearnDash uses now belongs to the current company; the progress of a company
        // the person left was kept in _xfusion_progress_company_{id} when they moved.
        $key = ($this->viewCompanyId !== null && $this->viewCompanyId !== $this->currentCompanyId)
            ? \App\Services\CompanyMembershipService::PROGRESS_ARCHIVE_PREFIX.$this->viewCompanyId
            : \App\Services\CompanyMembershipService::LD_PROGRESS_META;
        $mv = \App\Models\WpUserMeta::query()->where('user_id', $this->userId)->where('meta_key', $key)->value('meta_value');
        $un = @unserialize(is_string($mv) ? $mv : '', ['allowed_classes' => false]);

        $this->courseProgress = self::buildCourseProgressRows(is_array($un) ? $un : []);
        $this->scoringGroups = self::buildScoringGroups($this->userId);
    }

    /**
     * @param  \Illuminate\Support\Collection|object|array  $metaCollection
     */
    private static function metaScalar(mixed $metaCollection, string $key): string
    {
        if (! is_object($metaCollection) || ! method_exists($metaCollection, 'where')) {
            return '';
        }

        $row = $metaCollection->where('meta_key', '=', $key)->first();

        if ($row === null) {
            return '';
        }

        $v = is_object($row) ? ($row->meta_value ?? '') : ($row['meta_value'] ?? '');
        if (is_array($v)) {
            $v = $v[0] ?? '';
        }

        return trim((string) $v);
    }

    /**
     * @param  array<string|int, mixed>  $courseUser
     * @return list<array{course_id: int, title: string, completed: int, total: int, percent: int}>
     */
    private static function buildCourseProgressRows(array $courseUser): array
    {
        $topicDone = self::collectTopicCompletionFlags($courseUser);

        if ($topicDone === []) {
            return [];
        }

        // Two queries for everything, instead of one per topic (and again per topic for every course):
        // the page used to take over 25 seconds for a person with many completed topics.
        self::preloadTopicCourses(array_map('intval', array_keys($topicDone)));
        $topicsByCourse = self::publishedTopicsByCourse();

        $courseIds = [];

        foreach (array_keys($topicDone) as $topicId) {
            $cid = self::courseIdForTopic((int) $topicId);
            if ($cid > 0) {
                $courseIds[$cid] = true;
            }
        }

        $courseIds = array_keys($courseIds);
        sort($courseIds);

        $rows = [];

        foreach ($courseIds as $courseId) {
            $fromLd = $topicsByCourse[$courseId] ?? [];
            $fromProgress = [];

            foreach (array_keys($topicDone) as $tid) {
                if (self::courseIdForTopic((int) $tid) === $courseId) {
                    $fromProgress[] = (int) $tid;
                }
            }

            $union = array_values(array_unique(array_merge($fromLd, $fromProgress)));
            $total = count($union);

            if ($total < 1) {
                continue;
            }

            $done = 0;

            foreach ($union as $tid) {
                if (! empty($topicDone[(int) $tid])) {
                    $done++;
                }
            }

            $percent = (int) round($done / $total * 100);

            $coursePost = WpPost::find($courseId);

            $rows[] = [
                'course_id' => $courseId,
                'title' => $coursePost->post_title ?? "Course #{$courseId}",
                'completed' => $done,
                'total' => $total,
                'percent' => $percent,
            ];
        }

        usort($rows, static fn ($a, $b) => strcmp((string) $a['title'], (string) $b['title']));

        return $rows;
    }

    /**
     * @param  array<string|int, mixed>  $courseUser
     * @return array<int, bool> topic ID → selesai
     */
    private static function collectTopicCompletionFlags(array $courseUser): array
    {
        $out = [];

        foreach ($courseUser as $block) {
            if (! is_array($block)) {
                continue;
            }

            $topics = $block['topics'] ?? null;

            if (! is_array($topics)) {
                continue;
            }

            foreach ($topics as $inner) {
                if (! is_array($inner)) {
                    continue;
                }

                foreach ($inner as $topicId => $flag) {
                    $tid = (int) $topicId;

                    if ($tid < 1) {
                        continue;
                    }

                    $done = $flag === 1 || $flag === true || $flag === '1';

                    if ($done) {
                        $out[$tid] = true;
                    } elseif (! array_key_exists($tid, $out)) {
                        $out[$tid] = false;
                    }
                }
            }
        }

        return $out;
    }

    /** @var array<int, int> topic id => course id (0 = none), filled by preloadTopicCourses() */
    private static array $topicCourseCache = [];

    /** @var array<int, array<int, string>> form id => [field id => label] */
    private static array $formLabelCache = [];

    /** @var array<string, array<string, string>> "user:form" => [field key => value] of the latest active entry */
    private static array $entryValueCache = [];

    /** Look up the course of many topics in one query (chunked) and remember the answers. */
    private static function preloadTopicCourses(array $topicIds): void
    {
        $topicIds = array_values(array_unique(array_filter($topicIds, static fn ($id) => $id > 0)));

        foreach (array_chunk($topicIds, 1000) as $chunk) {
            $found = WpPostMeta::query()
                ->whereIn('post_id', $chunk)
                ->where('meta_key', '=', 'course_id')
                ->pluck('meta_value', 'post_id');

            foreach ($chunk as $id) {
                self::$topicCourseCache[$id] = (int) ($found[$id] ?? 0);
            }
        }
    }

    private static function courseIdForTopic(int $topicId): int
    {
        if ($topicId < 1) {
            return 0;
        }

        if (! array_key_exists($topicId, self::$topicCourseCache)) {
            self::preloadTopicCourses([$topicId]);
        }

        return self::$topicCourseCache[$topicId] ?? 0;
    }

    /**
     * Published topics of every course, in menu order: [course id => [topic id, …]].
     * (Per course this used to scan the whole post-meta table for course_id = X.)
     *
     * @return array<int, list<int>>
     */
    private static function publishedTopicsByCourse(): array
    {
        $topicIds = WpPost::query()
            ->where('post_type', '=', 'sfwd-topic')
            ->where('post_status', '=', 'publish')
            ->orderBy('menu_order')
            ->pluck('ID')
            ->map(static fn ($id) => (int) $id)
            ->all();

        self::preloadTopicCourses($topicIds);

        $byCourse = [];
        foreach ($topicIds as $id) {
            $course = self::$topicCourseCache[$id] ?? 0;
            if ($course > 0) {
                $byCourse[$course][] = $id;
            }
        }

        return $byCourse;
    }

    /**
     * @return list<int>
     */
    private static function topicIdsForCourse(int $courseId): array
    {
        if ($courseId < 1) {
            return [];
        }

        $ids = WpPostMeta::query()
            ->where('meta_key', '=', 'course_id')
            ->where('meta_value', '=', (string) $courseId)
            ->pluck('post_id');

        if ($ids->isEmpty()) {
            return [];
        }

        return WpPost::query()
            ->whereIn('ID', $ids)
            ->where('post_type', '=', 'sfwd-topic')
            ->where('post_status', '=', 'publish')
            ->orderBy('menu_order')
            ->pluck('ID')
            ->map(static fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Arc segments (semicircle) for zone colours; geometry matches tick marks (0 → max).
     *
     * @return list<array{d: string, stroke: string}>
     */
    public static function scoringGaugeArcSegmentPaths(): array
    {
        $max = self::SCORING_GROUP_GAUGE_MAX;
        $b1 = self::SCORING_GAUGE_ZONE_RED_BELOW;
        $b2 = self::SCORING_GAUGE_ZONE_AMBER_BELOW;

        return [
            ['d' => self::gaugeArcSegmentDPath(0.0, min($b1, $max), $max), 'stroke' => self::SCORING_GAUGE_COLOR_RED],
            ['d' => self::gaugeArcSegmentDPath(min($b1, $max), min($b2, $max), $max), 'stroke' => self::SCORING_GAUGE_COLOR_AMBER],
            ['d' => self::gaugeArcSegmentDPath(min($b2, $max), $max, $max), 'stroke' => self::SCORING_GAUGE_COLOR_GREEN],
        ];
    }

    private static function gaugeArcSegmentDPath(float $valueFrom, float $valueTo, float $max): string
    {
        $r = 75.0;
        $cx = 110.0;
        $cy = 110.0;

        if ($max <= 0.00001 || $valueTo <= $valueFrom) {
            return 'M 35 110 A 75 75 0 0 1 35 110';
        }

        $t1 = pi() * (1 - $valueFrom / $max);
        $t2 = pi() * (1 - $valueTo / $max);
        $x1 = $cx + $r * cos($t1);
        $y1 = $cy - $r * sin($t1);
        $x2 = $cx + $r * cos($t2);
        $y2 = $cy - $r * sin($t2);

        return sprintf('M %.3f %.3f A 75 75 0 0 1 %.3f %.3f', $x1, $y1, $x2, $y2);
    }

    /**
     * @return array{needle: string, label: string}
     */
    private static function gaugeZoneMeta(?float $gaugeValue): array
    {
        if ($gaugeValue === null) {
            return [
                'needle' => self::SCORING_GAUGE_COLOR_NEUTRAL,
                'label' => 'No data',
            ];
        }

        if ($gaugeValue < self::SCORING_GAUGE_ZONE_RED_BELOW) {
            return [
                'needle' => self::SCORING_GAUGE_COLOR_RED,
                'label' => 'Needs improvement',
            ];
        }

        if ($gaugeValue < self::SCORING_GAUGE_ZONE_AMBER_BELOW) {
            return [
                'needle' => self::SCORING_GAUGE_COLOR_AMBER,
                'label' => 'Progressing',
            ];
        }

        return [
            'needle' => self::SCORING_GAUGE_COLOR_GREEN,
            'label' => 'Excellent',
        ];
    }

    /**
     * @return list<array{id: int, title: string, description: string|null, average: float|null, gauge_value: float|null, gauge_needle_deg: float, gauge_needle_color: string, gauge_zone_label: string, total_fields: int, responses_answered: int, rows: list<array{form_title: string, field_label: string, value: string, numeric: float|null}>}>
     */
    private static function buildScoringGroups(int $userId): array
    {
        $groups = CourseScoringGroupModel::query()
            ->with('details')
            ->orderBy('title')
            ->get();

        $formLabels = [];

        $out = [];

        foreach ($groups as $group) {
            // Only the fields actually connected to this group (field chosen, weight not 0), as on the
            // Course scoring edit page ("5/6 connected"). Every field of every form is stored for each group,
            // so counting them all gave every group the same average and the same number of answers.
            $connected = self::connectedDetails($group->details);
            if ($connected->isEmpty()) {
                continue;
            }

            $rows = self::detailRows($connected, $userId, $formLabels);

            // Same rule as the gauge on the WordPress side (course-scoring-group-gauge-shortcode.php):
            // weighted mean sum(score x weight) / sum(weight) over the answers that are a whole number 1-5.
            // Free text, percentages and other numbers are not scores.
            $weightedSum = 0.0;
            $weightTotal = 0.0;
            $responsesAnswered = 0;
            foreach ($rows as $row) {
                if ($row['numeric'] === null) {
                    continue;
                }
                $responsesAnswered++;
                $weightedSum += $row['numeric'] * $row['weight'];
                $weightTotal += $row['weight'];
            }

            $avg = $weightTotal > 0 ? round($weightedSum / $weightTotal, 2) : null;
            $totalFields = count($rows);

            $gaugeMax = self::SCORING_GROUP_GAUGE_MAX;
            $gaugeValue = $avg === null ? null : min(max($avg, 0.0), $gaugeMax);
            $needleDeg = $gaugeValue === null
                ? -90.0
                : -90.0 + ($gaugeValue / $gaugeMax) * 180.0;

            $zone = self::gaugeZoneMeta($gaugeValue);

            $out[] = [
                'id' => (int) $group->id,
                'title' => (string) $group->title,
                'description' => $group->description,
                'average' => $avg,
                'gauge_value' => $gaugeValue,
                'gauge_needle_deg' => $needleDeg,
                'gauge_needle_color' => $zone['needle'],
                'gauge_zone_label' => $zone['label'],
                'total_fields' => $totalFields,
                'responses_answered' => $responsesAnswered,
                // No 'rows' here: the field-by-field table of every group came to ~22,000 rows (17 MB of page
                // plus 4.6 MB of Livewire state). It is loaded per group when someone opens it (rowsFor()).
            ];
        }

        return $out;
    }

    /**
     * The field-by-field table of one scoring group, built when it is opened.
     *
     * @return list<array{form_title: string, field_label: string, value: string, numeric: float|null}>
     */
    public function rowsFor(int $groupId): array
    {
        $group = CourseScoringGroupModel::query()->with('details')->find($groupId);
        if ($group === null) {
            return [];
        }

        $formLabels = [];

        return self::detailRows(self::connectedDetails($group->details), $this->userId, $formLabels);
    }

    /**
     * The fields that count for a group: a form and a field chosen, and a weight above 0 (an empty weight
     * counts as 1). Every other field of every form is stored for the group too, with weight 0.
     *
     * @param  \Illuminate\Support\Collection<int, CourseScoringGroupDetail>  $details
     * @return \Illuminate\Support\Collection<int, CourseScoringGroupDetail>
     */
    private static function connectedDetails($details)
    {
        return $details->filter(static fn (CourseScoringGroupDetail $d): bool => (int) $d->form_id >= 1 && $d->isConnected());
    }

    /**
     * A score is a whole number from 1 to 5 written as a plain number (a radio value or a number input),
     * exactly as the WordPress gauge reads it. Anything else gives null.
     */
    private static function parseScaleScore(?string $raw): ?float
    {
        if ($raw === null) {
            return null;
        }

        $s = str_replace(',', '.', trim($raw));
        if ($s === '' || ! preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return null;
        }

        $n = (float) $s;
        if ($n < 1.0 || $n > 5.0 || abs($n - round($n)) >= 0.00001) {
            return null;
        }

        return (float) (int) round($n);
    }

    /**
     * @param  iterable<CourseScoringGroupDetail>  $details
     * @param  array<int, string>  $formLabels
     * @return list<array{form_title: string, field_label: string, value: string, numeric: float|null}>
     */
    private static function detailRows(iterable $details, int $userId, array &$formLabels): array
    {
        $rows = [];

        foreach ($details as $detail) {
            $formId = (int) $detail->form_id;
            $fieldId = (int) $detail->field_id;

            $raw = self::latestEntryFieldValue($userId, $formId, $fieldId);

            $rows[] = [
                'form_title' => self::formTitleCached($formId, $formLabels),
                'field_label' => self::gfFieldLabel($formId, $fieldId),
                'value' => self::displayScoreValue($raw),
                'numeric' => self::parseScaleScore($raw),
                'weight' => $detail->weight === null ? 1.0 : max(0.0, (float) $detail->weight),
            ];
        }

        return $rows;
    }

    private function loadCompanyHistory(): void
    {
        $active = fn () => WpGfEntry::query()->where('created_by', $this->userId)->whereIn('status', ['active', 'Active', 'ACTIVE']);

        $this->entryTotals = [
            'total' => (int) $active()->count(),
            'stamped' => (int) $active()->whereExists(function ($q) {
                $q->selectRaw('1')->from('gf_entry_meta as xh')
                    ->whereColumn('xh.entry_id', 'gf_entry.id')
                    ->where('xh.meta_key', \App\Services\CompanyMembershipService::ENTRY_COMPANY_META);
            })->count(),
        ];

        if (! \App\Services\CompanyMembershipService::ready()) {
            return;
        }

        $stays = \App\Models\CompanyMembership::query()->with('company:id,title')
            ->where('user_id', $this->userId)->orderBy('joined_at')->get();

        $counted = [];
        foreach ($stays as $stay) {
            $cid = (int) $stay->company_id;
            $counted[$cid] ??= (int) \App\Services\CompanyMembershipService::limitEntriesToCompany($active(), $cid)->count();

            $this->companyHistory[] = [
                'company_id' => $stay->company ? $cid : null, // null when the company no longer exists
                'company' => $stay->company?->title ?? ('Company #'.$cid),
                'joined' => $stay->joined_at ? (string) $stay->joined_at : null,
                'left' => $stay->left_at ? (string) $stay->left_at : null,
                'counted' => $counted[$cid],
            ];
        }
    }

    /** Group ids whose field table is open. @var list<int> */
    public array $openGroups = [];

    /** Field table filter: all | filled | empty. */
    public string $fieldFilter = 'all';

    /** Text typed in the field table search box. */
    public string $fieldSearch = '';

    public function setFieldFilter(string $filter): void
    {
        $this->fieldFilter = in_array($filter, ['all', 'filled', 'empty'], true) ? $filter : 'all';
    }

    public function toggleGroup(int $groupId): void
    {
        $this->openGroups = in_array($groupId, $this->openGroups, true)
            ? array_values(array_diff($this->openGroups, [$groupId]))
            : array_merge($this->openGroups, [$groupId]);
    }

    /**
     * @param  array<int, string>  $cache
     */
    private static function formTitleCached(int $formId, array &$cache): string
    {
        if ($formId < 1) {
            return '—';
        }

        if (isset($cache[$formId])) {
            return $cache[$formId];
        }

        $f = WpGfForm::find($formId);

        $cache[$formId] = $f !== null ? (string) $f->title : "Form #{$formId}";

        return $cache[$formId];
    }

    private static function gfFieldLabel(int $formId, int $fieldId): string
    {
        if ($formId < 1 || $fieldId < 1) {
            return "Field #{$fieldId}";
        }

        // The form's field list is read and decoded once per form, not once per field.
        if (! array_key_exists($formId, self::$formLabelCache)) {
            $labels = [];
            $meta = WpGfFormMeta::query()->where('form_id', $formId)->first();
            $decoded = ($meta !== null && is_string($meta->display_meta) && $meta->display_meta !== '')
                ? json_decode($meta->display_meta)
                : null;
            $fields = is_object($decoded) ? ($decoded->fields ?? []) : [];

            foreach (is_array($fields) ? $fields : [] as $field) {
                if (! is_object($field)) {
                    continue;
                }
                $id = (int) ($field->id ?? 0);
                $label = $field->label ?? null;
                // The first field with an id wins, as before.
                if (! array_key_exists($id, $labels)) {
                    $labels[$id] = is_string($label) && $label !== '' ? $label : '';
                }
            }

            self::$formLabelCache[$formId] = $labels;
        }

        $label = self::$formLabelCache[$formId][$fieldId] ?? '';

        return $label !== '' ? $label : "Field #{$fieldId}";
    }

    private static function latestEntryFieldValue(int $userId, int $formId, int $fieldId): ?string
    {
        if ($formId < 1 || $fieldId < 1 || $userId < 1) {
            return null;
        }

        // The latest entry and all its values are read once per form, not once per field.
        $cacheKey = $userId.':'.$formId.':'.(self::$scopeCompanyId ?? 'all');
        if (! array_key_exists($cacheKey, self::$entryValueCache)) {
            $values = [];
            $entryQuery = WpGfEntry::query();
            if (self::$scopeCompanyId !== null) {
                \App\Services\CompanyMembershipService::limitEntriesToCompany($entryQuery, (int) self::$scopeCompanyId);
            }
            $entry = $entryQuery
                ->where('created_by', $userId)
                ->where('form_id', $formId)
                ->whereIn('status', ['active', 'Active', 'ACTIVE'])
                ->orderByDesc('id')
                ->first();

            if ($entry !== null) {
                $metas = WpGfEntryMeta::query()
                    ->where('entry_id', $entry->id)
                    ->where('form_id', $formId)
                    ->get();

                foreach ($metas as $m) {
                    $k = explode('.', (string) $m->meta_key)[0] ?? '';
                    // The first value of a field wins, as before.
                    if (! array_key_exists($k, $values)) {
                        $values[$k] = (string) $m->meta_value;
                    }
                }
            }

            self::$entryValueCache[$cacheKey] = $values;
        }

        return self::$entryValueCache[$cacheKey][(string) $fieldId] ?? null;
    }

    private static function displayScoreValue(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return '—';
        }

        return $raw;
    }

    private static function parseNumericScore(?string $raw): ?float
    {
        if ($raw === null) {
            return null;
        }

        $s = trim($raw);

        if ($s === '' || $s === '-') {
            return null;
        }

        if (str_contains($s, '|')) {
            $parts = array_filter(array_map('trim', explode('|', $s)));
            $nums = [];

            foreach ($parts as $p) {
                $n = self::parseSingleNumber($p);
                if ($n !== null) {
                    $nums[] = $n;
                }
            }

            return $nums === [] ? null : array_sum($nums) / count($nums);
        }

        return self::parseSingleNumber($s);
    }

    private static function parseSingleNumber(string $s): ?float
    {
        $s = str_replace(',', '.', preg_replace('/[^\d\.\-]/', '', $s) ?? '');
        if ($s === '' || $s === '-' || $s === '.' || $s === '-.') {
            return null;
        }
        if (! is_numeric($s)) {
            return null;
        }

        return (float) $s;
    }

    public function render()
    {
        return view('livewire.user-detail');
    }
}
