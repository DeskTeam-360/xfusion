<?php

namespace App\Livewire\Form;

use App\Models\CourseScoringGroup as CourseScoringGroupModel;
use App\Models\CourseScoringGroupDetail;
use App\Models\WpGfForm;
use App\Models\WpGfFormMeta;
use Illuminate\Support\Collection;
use Livewire\Component;

class CourseScoringGroup extends Component
{
    /** Non-input GF types skipped when listing or resolving CSV question → field_id. */
    private const GF_INPUT_SKIP_TYPES = [
        'html', 'section', 'page', 'submit', 'captcha', 'honeypot', 'password',
    ];

    /** Set from edit route only; empty on create screen. */
    public ?string $dataId = null;

    public string $title = '';

    public ?string $description = null;

    /**
     * @var list<array{form_id: int|null, search: string, connected_count: int}>
     */
    public array $blocks = [];

    /** @var array<int, list<array{id: int, title: string}>> Server-side GF search results per block index. */
    public array $pickerResults = [];

    /** Parsed GF fields per form_id for the current request. */
    private static array $gfFieldsCache = [];

    public function mount(?string $dataId = null): void
    {
        $this->dataId = $dataId !== null && $dataId !== '' ? $dataId : null;

        if ($this->dataId !== null) {
            $group = CourseScoringGroupModel::with('details')->findOrFail((int) $this->dataId);
            $this->title = (string) $group->title;
            $this->description = $group->description;
            $this->hydrateBlocksFromGroup($group);
        }
    }

    private function hydrateBlocksFromGroup(CourseScoringGroupModel $group): void
    {
        $this->blocks = [];

        /** @var Collection<string, Collection<int, CourseScoringGroupDetail>> $byForm */
        $byForm = $group->details->groupBy('form_id');

        $formIds = $byForm->keys()
            ->map(static fn ($k) => (int) $k)
            ->filter(static fn (int $id) => $id > 0)
            ->values();

        $formTitles = $formIds->isEmpty()
            ? collect()
            : WpGfForm::query()->whereIn('id', $formIds)->pluck('title', 'id');

        foreach ($byForm as $formIdString => $rows) {
            $fid = (int) $formIdString;
            if ($fid < 1) {
                continue;
            }

            $connectedCount = $rows->filter(static fn (CourseScoringGroupDetail $d): bool => $d->isConnected())->count();

            $this->blocks[] = [
                'form_id' => $fid,
                'search' => (string) ($formTitles->get($fid) ?? "Form #{$fid}"),
                'connected_count' => $connectedCount,
            ];
        }

        if (count($this->blocks) === 0) {
            $this->blocks[] = $this->emptyBlock();
        }
    }

    public function searchPickerForms(int $index, string $query): void
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            unset($this->pickerResults[$index]);

            return;
        }

        $needle = addcslashes($query, '%_\\');

        $this->pickerResults[$index] = WpGfForm::query()
            ->where('is_active', 1)
            ->where('is_trash', 0)
            ->where('title', 'like', '%'.$needle.'%')
            ->orderBy('title')
            ->limit(25)
            ->get(['id', 'title'])
            ->map(static fn ($f) => ['id' => (int) $f->id, 'title' => (string) $f->title])
            ->all();
    }

    /** @return array{form_id: int|null, search: string, connected_count: int} */
    private function emptyBlock(): array
    {
        return ['form_id' => null, 'search' => '', 'connected_count' => 0];
    }

    public function saveNew(): void
    {
        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $g = CourseScoringGroupModel::create([
            'title' => trim($this->title),
            'description' => $this->description !== null ? trim((string) $this->description) : null,
        ]);

        $this->dispatch('swal:alert', data: [
            'icon' => 'success',
            'title' => 'Group created. You can add Gravity Forms and fields on this page.',
        ]);

        $this->redirect(route('course-scoring-group.edit', ['course_scoring_group' => $g->id]));
    }

    public function addFormBlock(): void
    {
        $this->blocks[] = $this->emptyBlock();
    }

    public function removeFormBlock(int $index): void
    {
        unset($this->blocks[$index]);
        $this->blocks = array_values($this->blocks);

        if (count($this->blocks) === 0) {
            $this->blocks[] = $this->emptyBlock();
        }
    }

    public function pickForm(int $index, int $formId): void
    {
        if (! isset($this->blocks[$index])) {
            return;
        }

        $form = WpGfForm::find($formId);
        $this->blocks[$index]['form_id'] = $formId;
        $this->blocks[$index]['search'] = $form !== null ? (string) $form->title : ('Form #'.$formId);
        $this->blocks[$index]['connected_count'] = 0;
        unset($this->pickerResults[$index]);
    }

    public function totalFieldsForForm(int $formId): int
    {
        return count(self::gfFieldsForFormId($formId));
    }

    public function clearForm(int $index): void
    {
        if (! isset($this->blocks[$index])) {
            return;
        }

        $this->blocks[$index]['form_id'] = null;
        $this->blocks[$index]['search'] = '';
        $this->blocks[$index]['connected_count'] = 0;
        unset($this->pickerResults[$index]);
    }

    /** @return list<array{id: int, label: string, type: string}> All Gravity Forms input fields (any type except structural). */
    public static function gfFieldsForFormId(?int $formId): array
    {
        return self::gfInputFieldsForFormId($formId);
    }

    /**
     * All Gravity Forms input fields (any type except structural) — used for CSV import label matching.
     *
     * @return list<array{id: int, label: string, admin_label: string, type: string}>
     */
    public static function gfInputFieldsForFormId(?int $formId): array
    {
        if ($formId === null || $formId < 1) {
            return [];
        }

        if (isset(self::$gfFieldsCache[$formId])) {
            return self::$gfFieldsCache[$formId];
        }

        // Reading and decoding a form's whole definition (hundreds of KB of JSON) once per form and per
        // request made the edit page take ~9 s. The small field list is kept for a day and replaced as soon
        // as Gravity Forms saves the form (its date_updated changes, so the key changes).
        $version = (string) WpGfForm::query()->where('id', $formId)->value('date_updated');
        $fields = \Illuminate\Support\Facades\Cache::remember(
            'gf.input_fields.'.$formId.'.'.md5($version),
            86400,
            fn () => self::computeGfInputFields($formId)
        );

        return self::$gfFieldsCache[$formId] = $fields;
    }

    /** @return list<array{id: int, label: string, admin_label: string, type: string}> */
    private static function computeGfInputFields(int $formId): array
    {
        /** @var WpGfFormMeta|null $meta */
        $meta = WpGfFormMeta::query()->where('form_id', $formId)->first();
        if ($meta === null) {
            return [];
        }

        $raw = $meta->display_meta ?? null;
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode((string) $raw);
        if (! is_object($decoded) || ! isset($decoded->fields) || ! is_array($decoded->fields)) {
            return [];
        }

        $out = [];
        foreach ($decoded->fields as $field) {
            if (! is_object($field)) {
                continue;
            }

            $id = isset($field->id) ? (int) $field->id : 0;
            if ($id <= 0) {
                continue;
            }

            $type = isset($field->type) ? strtolower((string) $field->type) : '';
            if ($type === '' || in_array($type, self::GF_INPUT_SKIP_TYPES, true)) {
                continue;
            }

            $label = isset($field->label) ? trim((string) $field->label) : '';
            $adminLabel = isset($field->adminLabel) ? trim((string) $field->adminLabel) : '';

            $out[] = [
                'id' => $id,
                'label' => $label !== '' ? $label : ('Field #'.$id),
                'admin_label' => $adminLabel,
                'type' => $type,
            ];
        }

        return $out;
    }

    /**
     * Match CSV "Question" text to a GF field id (all input types, not only radio/number).
     */
    public static function gfResolveFieldIdByQuestion(?int $formId, string $question): ?int
    {
        if ($formId === null || $formId < 1) {
            return null;
        }

        $needle = self::normalizeFieldLabelText($question);
        if ($needle === '') {
            return null;
        }

        foreach (self::gfInputFieldsForFormId($formId) as $field) {
            foreach (self::fieldLabelCandidates($field) as $candidate) {
                if (self::normalizeFieldLabelText($candidate) === $needle) {
                    return (int) $field['id'];
                }
            }
        }

        foreach (self::gfInputFieldsForFormId($formId) as $field) {
            foreach (self::fieldLabelCandidates($field) as $candidate) {
                if (strcasecmp(self::normalizeFieldLabelText($candidate), $needle) === 0) {
                    return (int) $field['id'];
                }
            }
        }

        $suffixId = self::gfResolveFieldIdByLabelSuffix($formId, $needle);
        if ($suffixId !== null) {
            return $suffixId;
        }

        return self::gfResolveFieldIdByPrefixMatch($formId, $needle);
    }

    /**
     * CSV labels like "SWOT – Strengths" / "SWOT â€" Strengths" when GF label is only "Strengths".
     */
    public static function gfResolveFieldIdByLabelSuffix(int $formId, string $question): ?int
    {
        $needle = self::normalizeFieldLabelText($question);
        $suffix = self::extractCategoryFieldSuffix($needle);
        if ($suffix === null) {
            return null;
        }

        foreach (self::gfInputFieldsForFormId($formId) as $field) {
            foreach (self::fieldLabelCandidates($field) as $candidate) {
                $label = self::normalizeFieldLabelText($candidate);
                if ($label === $suffix || strcasecmp($label, $suffix) === 0) {
                    return (int) $field['id'];
                }
                if (str_ends_with($label, '-'.$suffix) || str_ends_with($label, ' '.$suffix)) {
                    return (int) $field['id'];
                }
            }
        }

        return null;
    }

    /**
     * @return string|null Sub-label after SWOT/PESTLE prefix (e.g. "Strengths", "Political").
     */
    public static function extractCategoryFieldSuffix(string $normalized): ?string
    {
        if ($normalized === '') {
            return null;
        }

        if (preg_match('/[-]([^-]+)$/u', $normalized, $matches)) {
            $suffix = trim((string) $matches[1]);

            return $suffix !== '' && strlen($suffix) >= 2 ? $suffix : null;
        }

        if (preg_match('/^(?:SWOT|PESTLE)\s*["\x{2013}\x{2014}\-]\s*(.+)$/iu', $normalized, $matches)) {
            $suffix = trim((string) $matches[1]);

            return $suffix !== '' ? $suffix : null;
        }

        return null;
    }

    /**
     * Long labels: CSV/GF may differ slightly (dash type, truncation). Match if one starts with the other.
     */
    public static function gfResolveFieldIdByPrefixMatch(int $formId, string $needle, int $minOverlap = 48): ?int
    {
        $bestId = null;
        $bestOverlap = 0;

        foreach (self::gfInputFieldsForFormId($formId) as $field) {
            foreach (self::fieldLabelCandidates($field) as $candidate) {
                $hay = self::normalizeFieldLabelText($candidate);
                if ($hay === '') {
                    continue;
                }

                $overlap = 0;
                if (str_starts_with($hay, $needle)) {
                    $overlap = strlen($needle);
                } elseif (str_starts_with($needle, $hay)) {
                    $overlap = strlen($hay);
                }

                if ($overlap >= $minOverlap && $overlap > $bestOverlap) {
                    $bestOverlap = $overlap;
                    $bestId = (int) $field['id'];
                }
            }
        }

        return $bestId;
    }

    /**
     * @param  array{label: string, admin_label?: string}  $field
     * @return list<string>
     */
    private static function fieldLabelCandidates(array $field): array
    {
        $candidates = [];
        foreach (['label', 'admin_label'] as $key) {
            $text = trim((string) ($field[$key] ?? ''));
            if ($text !== '' && ! in_array($text, $candidates, true)) {
                $candidates[] = $text;
            }
        }

        return $candidates;
    }

    public static function normalizeFieldLabelText(string $text): string
    {
        $text = self::repairUtf8Mojibake($text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = self::normalizeQuoteCharacters($text);
        $text = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', $text);
        // CSV "SWOT â€" Strengths" is often mojibake quote, not en-dash → treat as subsection separator.
        $text = preg_replace('/\b(SWOT|PESTLE)\s*["\']\s*/iu', '$1 - ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        $text = self::normalizeDashCharacters($text);
        // CSV export sometimes ends with ".." while GF has a single period.
        $text = preg_replace('/\.+$/u', '.', $text) ?? $text;

        return $text;
    }

    /**
     * Unify em/en dash and CSV mojibake (â€") so "script—challenge" matches across sources.
     */
    public static function normalizeDashCharacters(string $text): string
    {
        $text = self::stripInvisibleCharacters($text);
        $text = preg_replace('/â€[\x{0093}\x{0094}\x{0096}\x{0097}\x{009C}\x{009D}]/u', '-', $text) ?? $text;
        $text = preg_replace('/[\x{2013}\x{2014}\x{2015}\x{2212}]/u', '-', $text) ?? $text;
        $text = preg_replace('/\s*-\s*/', '-', $text) ?? $text;

        return $text;
    }

    /**
     * Normalize GF / CSV form titles for lookup (mojibake, quotes). Keeps spaced " - " separators.
     */
    public static function normalizeFormTitleText(string $text): string
    {
        $text = self::repairUtf8Mojibake($text);
        $text = self::stripInvisibleCharacters($text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = self::normalizeQuoteCharacters($text);
        $text = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', $text);
        $text = self::replaceMojibakeDashesInTitle($text);
        $text = preg_replace('/[\x{2013}\x{2014}\x{2015}\x{2212}]/u', ' - ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);

        return self::trimFormTitleEdges($text);
    }

    /**
     * Zero-width space (â€‹) and similar — must not become trailing " - ".
     */
    public static function stripInvisibleCharacters(string $text): string
    {
        $text = str_replace(['â€‹', 'â€Œ', 'â€Ž', 'â€', 'ï»¿'], '', $text);

        return preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $text) ?? $text;
    }

    /**
     * Only dash-like â€X triplets → " - ", not zero-width bytes.
     */
    public static function replaceMojibakeDashesInTitle(string $text): string
    {
        return preg_replace('/â€[\x{0093}\x{0094}\x{0096}\x{0097}\x{009C}\x{009D}]/u', ' - ', $text) ?? $text;
    }

    /**
     * Remove trailing " -" artifacts after stripping invisible chars.
     */
    public static function trimFormTitleEdges(string $text): string
    {
        $text = trim($text);

        return preg_replace('/(?:\s*-\s*)+$/u', '', $text) ?? $text;
    }

    /**
     * Secondary lookup key: same title with straight quotes removed.
     */
    public static function normalizeFormTitleAlias(string $text): string
    {
        $text = self::normalizeFormTitleText($text);

        return (string) preg_replace('/["\']+/u', '', $text);
    }

    /**
     * Fix UTF-8 mojibake from Excel/CSV export (UTF-8 smart quotes read as Latin-1 bytes).
     * e.g. â€œ → “, â€ → ”, â€™ → ’
     */
    public static function repairUtf8Mojibake(string $text): string
    {
        if ($text === '' || ! str_contains($text, 'â€') && ! str_contains($text, 'Ã')) {
            return $text;
        }

        static $map = null;
        if ($map === null) {
            $map = [
                'â€œ' => "\u{201C}",
                'â€\u{009D}' => "\u{201D}",
                'â€' => "\u{201D}",
                'â€˜' => "\u{2018}",
                'â€™' => "\u{2019}",
                'â€¦' => "\u{2026}",
                'Ã©' => 'é',
                'Ã¨' => 'è',
                'Ã«' => 'ë',
                'Ã´' => 'ô',
                'Ã¢' => 'â',
                'Ã¼' => 'ü',
                'Ã±' => 'ñ',
            ];
        }

        return str_replace(array_keys($map), array_values($map), $text);
    }

    /**
     * Map curly/smart quotes to straight ASCII so CSV and GF labels match.
     */
    public static function normalizeQuoteCharacters(string $text): string
    {
        return strtr($text, [
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{201E}" => '"',
            "\u{00AB}" => '"',
            "\u{00BB}" => '"',
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201A}" => "'",
            '«' => '"',
            '»' => '"',
            '„' => '"',
            '‚' => "'",
        ]);
    }

    public function saveExisting(): void
    {
        if ($this->dataId === null) {
            return;
        }

        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'blocks' => 'present|array',
        ]);

        $group = CourseScoringGroupModel::findOrFail((int) $this->dataId);
        $group->update([
            'title' => trim($this->title),
            'description' => $this->description !== null ? trim((string) $this->description) : null,
        ]);

        // Field-level connections/weights are managed on the per-form "Edit fields" page —
        // this only tracks which forms belong to the group and drops removed ones.
        $activeFormIds = [];
        foreach ($this->blocks as $block) {
            $formId = isset($block['form_id']) ? (int) $block['form_id'] : 0;
            if ($formId > 0) {
                $activeFormIds[$formId] = true;
            }
        }

        CourseScoringGroupDetail::query()
            ->where('course_scoring_group_id', $group->id)
            ->when($activeFormIds !== [], fn ($q) => $q->whereNotIn('form_id', array_keys($activeFormIds)), fn ($q) => $q)
            ->delete();

        $this->dispatch('swal:alert', data: [
            'icon' => 'success',
            'title' => 'Saved.',
        ]);
    }

    public function render()
    {
        return view('livewire.form.course-scoring-group');
    }
}
