<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\TopicTag;
use App\Models\TopicTagRequest;
use App\Services\TagEditor;
use App\Services\TopicTagRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Tags and tag requests on the Categories page (Task #175, "Accounts, roles and admins" of 11 November:
 * if it belongs to the tree it goes in the app). The same people who change the category list decide,
 * CategoryPolicy: the system admin and the area admin of the top area.
 */
class TagController extends Controller
{
    public function store(Request $request, TagEditor $editor): RedirectResponse
    {
        Gate::authorize('manage', Category::class);

        $tag = $editor->create($request->only(['name', 'category', 'description']));

        return back()->with('success', __('categories.tags.added', ['name' => $tag->name]));
    }

    public function update(Request $request, TopicTag $tag, TagEditor $editor): RedirectResponse
    {
        Gate::authorize('manage', Category::class);

        $editor->update($tag, $request->only(['name', 'category', 'description']));

        return back()->with('success', __('categories.tags.saved', ['name' => $tag->name]));
    }

    public function retire(TopicTag $tag, TagEditor $editor): RedirectResponse
    {
        Gate::authorize('manage', Category::class);

        $editor->setActive($tag, false);

        return back()->with('success', __('categories.tags.retired_flash', ['name' => $tag->name]));
    }

    public function restore(TopicTag $tag, TagEditor $editor): RedirectResponse
    {
        Gate::authorize('manage', Category::class);

        $editor->setActive($tag, true);

        return back()->with('success', __('categories.tags.restored', ['name' => $tag->name]));
    }

    public function approve(Request $request, TopicTagRequest $tagRequest, TopicTagRequestService $requests): RedirectResponse
    {
        Gate::authorize('manage', Category::class);

        $tag = $requests->approve($tagRequest, $request->user());

        return back()->with('success', __('categories.tags.request_approved', ['name' => $tag->name]));
    }

    public function reject(Request $request, TopicTagRequest $tagRequest, TopicTagRequestService $requests): RedirectResponse
    {
        Gate::authorize('manage', Category::class);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $requests->reject($tagRequest, $request->user(), filled($data['reason'] ?? null) ? trim($data['reason']) : null);

        return back()->with('success', __('categories.tags.request_rejected', ['name' => $tagRequest->proposed_name]));
    }
}
