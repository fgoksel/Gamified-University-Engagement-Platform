<?php

namespace App\Jobs;

use App\Imports\CsvDelimiter;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\User;
use App\Services\AreaInvitations;
use App\Services\AssignmentService;
use App\Services\StudentAccounts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * "Import a file" on a topic (Task #72): a file with a column of Neptun codes. With the
 * columns Full Name and Email as well, a code without an account gets a new, invited student
 * account first (Task #104), so an area admin needs no help from the system admin. With a
 * Course Code column, each row goes to the area below that has that code instead (Task #173):
 * the Neptun course export of a whole faculty in one file, which replaces the admin panel's
 * course enrolment import. The importer chooses the role either way.
 *
 * Each student gets the chosen role at the topic and at the topics above that the
 * importer ticked, so a topic above holds the union of the sets imported into it
 * (26 October, Q1). Nothing is added anywhere else, and a student who already has
 * the role at a topic is left as they are, so importing the same file again adds
 * nobody twice.
 *
 * Every role goes through AssignmentService::import(): the importer needs "Import
 * students" at each topic and may only give powers they may pass on there, so topics
 * above their own branch are refused (S3, 27 October). The rights are checked again
 * for every student, because they may change while the file is processed.
 */
class ImportTopicStudentsJob extends ImportCsvJob
{
    private ?Topic $topic = null;

    /** @var Collection<int, Topic>|null Ticked topics above, nearest first */
    private ?Collection $parents = null;

    private ?RoleDefinition $role = null;

    private ?User $importer = null;

    private ?int $semesterId = null;

    /** Students who got the role at the topic itself. */
    private int $added = 0;

    /** Accounts created for Neptun codes that had none (Task #104). */
    private int $created = 0;

    /** Students who already had it there. */
    private int $already = 0;

    /** @var array<int, int> topic id => students who got the role at that topic above */
    private array $addedAbove = [];

    /** @var array<string, Topic|false> course code => the area below with that code; false when several have it */
    private array $byCode = [];

    /** @var array<int, int> area id => people placed there by their Course Code (Task #173) */
    private array $addedByCode = [];

    /**
     * @param  int  $importerId  Who started the import; the result is sent to them.
     * @param  list<int>  $parentTopicIds  The topics above that were ticked.
     */
    public function __construct(
        string $path,
        int $importerId,
        public int $topicId,
        public int $roleId,
        public array $parentTopicIds = [],
        string $disk = 'local',
    ) {
        parent::__construct($path, $importerId, $disk);
    }

    protected function requiredColumns(): array
    {
        return ['neptun_code'];
    }

    protected function requiredColumnLabels(): array
    {
        return ['Neptun Code'];
    }

    protected function title(): string
    {
        return __('jobs.area_students.student_import');
    }

    /**
     * A file with only the Neptun Code column has no delimiter for the reader to find, and
     * it would then take the space in "Neptun Code" for one. Use the heading line's instead.
     */
    protected function csvSettings(): array
    {
        // Not a technical problem to retry: the same missing file would fail again.
        if ($this->path === '' || ! Storage::disk($this->disk)->fileExists($this->path)) {
            throw new InvalidArgumentException(__('jobs.area_students.file_not_found'));
        }

        $stream = Storage::disk($this->disk)->readStream($this->path);
        $heading = $stream ? (string) fgets($stream) : '';

        if ($stream) {
            fclose($stream);
        }

        return ['delimiter' => CsvDelimiter::fromHeading($heading)];
    }

    protected function prepare(): void
    {
        $this->added = $this->already = $this->created = 0;
        $this->addedAbove = [];

        $this->topic = Topic::query()->notArchived()->find($this->topicId);
        $this->role = RoleDefinition::query()->usable()->find($this->roleId);
        $this->importer = User::find($this->adminId);

        if ($this->topic === null) {
            throw new InvalidArgumentException(__('jobs.area_students.area_gone'));
        }

        if ($this->role === null || $this->importer === null) {
            throw new InvalidArgumentException(__('jobs.area_students.role_gone'));
        }

        // Only topics that are still above this one count.
        $above = array_slice($this->topic->lineageIds(), 1);
        $this->parents = Topic::query()
            ->whereIn('id', array_intersect($this->parentTopicIds, $above))
            ->notArchived()
            ->get()
            ->sortBy(fn (Topic $parent) => array_search($parent->id, $above, true))
            ->values();

        $this->semesterId = Semester::where('status', 'active')->orderByDesc('starts_at')->value('id');

        // Task #173: the areas below that a Course Code column can name, by their code. A code that
        // several areas share names none of them.
        $this->byCode = $this->addedByCode = [];
        $below = Topic::query()
            ->whereIn('id', DB::table('topic_closure')->where('ancestor_id', $this->topic->id)->where('distance', '>', 0)->select('descendant_id'))
            ->notArchived()
            ->whereNotNull('code')
            ->get();

        foreach ($below as $area) {
            $code = Str::upper(trim((string) $area->code));

            if ($code !== '') {
                $this->byCode[$code] = array_key_exists($code, $this->byCode) ? false : $area;
            }
        }
    }

    protected function processRow(array $row, int $line): void
    {
        $neptun = Str::upper(trim((string) ($row['neptun_code'] ?? '')));

        if ($neptun === '') {
            $this->skip($line, __('jobs.area_students.the_neptun_code_is_empty'));

            return;
        }

        $area = $this->areaOf($row, $neptun, $line);

        if ($area === null) {
            return;
        }

        // Whoever has the code (Task #171): the Neptun code only matches people; the role given
        // here decides what they do.
        $student = User::query()->where('neptun_code', $neptun)->first();
        $isNew = $student === null;
        $student ??= $this->createAccount($row, $neptun, $line, $area);

        if ($student === null) {
            return;
        }

        $addedHere = false;

        foreach ([$area, ...$this->parents] as $target) {
            $here = $target->id === $area->id;

            if ($this->holds($student, $target)) {
                if ($here) {
                    $this->already++;
                }

                continue;
            }

            try {
                app(AssignmentService::class)->import($this->importer, $target, $this->role, $student, $this->semesterId);
            } catch (ValidationException $e) {
                // About the student (for example an account that is not active yet): the same everywhere.
                $this->skip($line, __('jobs.area_students.row_problem', ['neptun' => $neptun, 'reason' => collect($e->errors())->flatten()->first()]));

                return;
            } catch (AuthorizationException $e) {
                if ($here) {
                    $this->skip($line, __('jobs.area_students.row_problem', ['neptun' => $neptun, 'reason' => $e->getMessage()]));

                    return;
                }

                $this->note($line, __('jobs.area_students.not_added', ['code' => $neptun, 'area' => $target->title, 'reason' => $e->getMessage()]));

                continue;
            }

            if ($here) {
                $this->added++;
                $addedHere = true;

                if ($area->isNot($this->topic)) {
                    $this->addedByCode[$area->id] = ($this->addedByCode[$area->id] ?? 0) + 1;
                }
            } else {
                $this->addedAbove[$target->id] = ($this->addedAbove[$target->id] ?? 0) + 1;
            }
        }

        // Someone who already had an account is told in the app (Task #176); a whole file sends no e-mails.
        if ($addedHere && ! $isNew) {
            app(AreaInvitations::class)->tellAdded($student, $area, $this->role, $this->importer, withMail: false);
        }
    }

    /**
     * Where the row's person gets the role: the area the import runs on, or with a Course Code the
     * area below that has this code (Task #173: the Neptun course export of a whole faculty in one
     * file). Null, and the row skipped, when no area or several areas below have the code.
     *
     * @param  array<string, mixed>  $row
     */
    private function areaOf(array $row, string $neptun, int $line): ?Topic
    {
        $code = Str::upper(trim((string) ($row['course_code'] ?? '')));

        if ($code === '') {
            return $this->topic;
        }

        $area = $this->byCode[$code] ?? null;

        if ($area === null || $area === false) {
            $names = ['neptun' => $neptun, 'code' => $code, 'area' => $this->topic->title];

            $this->skip($line, $area === false
                ? __('jobs.area_students.several_areas_have_code', $names)
                : __('jobs.area_students.no_area_has_code', $names));

            return null;
        }

        return $area;
    }

    protected function summary(): string
    {
        $text = $this->addedByCode === []
            ? __('jobs.area_students.added', ['count' => $this->added, 'role' => $this->role->name, 'area' => $this->topic->title])
            : __('jobs.area_students.added_by_code', ['count' => $this->added, 'role' => $this->role->name, 'area' => $this->topic->title]);

        foreach (Topic::query()->whereIn('id', array_keys($this->addedByCode))->orderBy('title')->get() as $course) {
            $text .= ' '.__('jobs.area_students.added_in', ['area' => $course->title, 'count' => $this->addedByCode[$course->id]]);
        }

        if ($this->created > 0) {
            $text .= ' '.__('jobs.area_students.accounts_created', ['count' => $this->created]);
        }

        if ($this->already > 0) {
            $text .= ' '.__('jobs.area_students.already', ['count' => $this->already]);
        }

        foreach ($this->parents as $parent) {
            $text .= ' '.__('jobs.area_students.also_added', ['area' => $parent->title, 'count' => $this->addedAbove[$parent->id] ?? 0]);
        }

        return $text;
    }

    /**
     * A Neptun code without an account (Task #104): with Full Name and Email in the file, the
     * account is created and invited the way the admin panel does it (StudentAccounts). Without
     * them, the row is skipped as before, with a hint how to create it. Returns null when skipped.
     *
     * @param  array<string, mixed>  $row
     */
    private function createAccount(array $row, string $neptun, int $line, Topic $area): ?User
    {
        $name = trim((string) ($row['full_name'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));

        // Another kind of account has this code: nothing to create, and nothing to add.
        if (User::where('neptun_code', $neptun)->exists()) {
            $this->skip($line, __('jobs.area_students.no_account', ['code' => $neptun]));

            return null;
        }

        if ($name === '' && $email === '') {
            $this->skip($line, __('jobs.area_students.no_account_add_columns', ['code' => $neptun]));

            return null;
        }

        $accounts = app(StudentAccounts::class);

        if (($problem = $accounts->problem($name, $email, $neptun)) !== null) {
            $this->skip($line, __('jobs.area_students.row_problem', ['neptun' => $neptun, 'reason' => $problem]));

            return null;
        }

        // No account for someone who could not get the role here anyway.
        $allowed = Gate::forUser($this->importer)->inspect('importRole', [RoleAssignment::class, $area, $this->role]);

        if ($allowed->denied()) {
            $this->skip($line, __('jobs.area_students.row_problem', ['neptun' => $neptun, 'reason' => $allowed->message()]));

            return null;
        }

        $this->created++;

        return $accounts->invite($name, $email, $neptun);
    }

    private function holds(User $student, Topic $topic): bool
    {
        return RoleAssignment::query()->active()
            ->where(['topic_id' => $topic->id, 'user_id' => $student->id, 'role_definition_id' => $this->role->id])
            ->exists();
    }
}
