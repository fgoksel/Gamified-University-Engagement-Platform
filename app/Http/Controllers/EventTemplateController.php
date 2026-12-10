<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * "Save as template" on the event form, and deleting a template (Sprint 5, U8). A template is the
 * organiser's own: it keeps the details and how long the event, its applications and its points
 * last, never the dates. Saving under a name that exists replaces that template.
 */
class EventTemplateController extends Controller
{
    /** At most this many templates per person: enough for every regular event, and a short list. */
    public const MAX = 20;

    public function store(Request $request): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('create', Event::class);

        $data = $request->validate([
            'template_name' => ['required', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'topic_tag_id' => ['nullable', 'integer'],
            'category' => ['nullable', 'string', 'max:50'],
            'owning_topic_id' => ['nullable', 'integer'],
            'audience_topic_id' => ['nullable', 'integer'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'application_type' => ['nullable', Rule::in(['fcfs', 'teacher_select'])],
            'points_value' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_hidden' => ['nullable', 'boolean'],
            'qr_enabled' => ['nullable', 'boolean'],
            'event_starts_at' => ['nullable', 'date'],
            'event_ends_at' => ['nullable', 'date'],
            'completion_deadline' => ['nullable', 'date'],
        ], [
            'template_name.required' => __('events.templates.give_a_name'),
        ]);

        $user = $request->user();
        $name = trim($data['template_name']);
        $exists = EventTemplate::query()->where('user_id', $user->id)->where('name', $name)->exists();

        if (! $exists && EventTemplate::query()->where('user_id', $user->id)->count() >= self::MAX) {
            return back()->with('error', __('events.templates.too_many', ['max' => self::MAX]));
        }

        $fields = collect($data)->only(EventTemplate::FIELDS)->all();
        $starts = filled($data['event_starts_at'] ?? null) ? Carbon::parse($data['event_starts_at']) : null;
        $ends = filled($data['event_ends_at'] ?? null) ? Carbon::parse($data['event_ends_at']) : null;
        $until = filled($data['completion_deadline'] ?? null) ? Carbon::parse($data['completion_deadline']) : null;

        // Lengths of time, not dates: the next event made from it starts on the day the organiser picks.
        $fields['duration_minutes'] = $starts && $ends && $ends->gt($starts) ? (int) $starts->diffInMinutes($ends) : null;
        $fields['points_days'] = $ends && $until && $until->gt($ends) ? (int) round($ends->diffInHours($until) / 24) : null;

        EventTemplate::updateOrCreate(['user_id' => $user->id, 'name' => $name], ['fields' => $fields]);

        return back()->with('success', $exists
            ? __('events.templates.replaced', ['name' => $name])
            : __('events.templates.saved', ['name' => $name]));
    }

    public function destroy(Request $request, EventTemplate $template): RedirectResponse
    {
        abort_unless($template->user_id === $request->user()->id, 404);

        $template->delete();

        return back()->with('success', __('events.templates.deleted', ['name' => $template->name]));
    }
}
