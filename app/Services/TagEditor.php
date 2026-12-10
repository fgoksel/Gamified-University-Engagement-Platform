<?php

namespace App\Services;

use App\Models\TopicTag;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The tags of the whole tree (UC-3.4), next to the categories in the app since Task #175 ("Accounts,
 * roles and admins": one Categories and tags page for the top area admin). Add, rename, move to
 * another category, retire and bring back; a retired tag is offered for no new event, and every event
 * that has it keeps it. Requests from organisers are approved or rejected by TopicTagRequestService.
 */
class TagEditor
{
    public const NAME_MAX = 255;

    public function __construct(private CategoryList $categories) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data): TopicTag
    {
        return TopicTag::create([...$this->validated($data, null), 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(TopicTag $tag, array $data): TopicTag
    {
        $tag->update($this->validated($data, $tag));

        return $tag;
    }

    public function setActive(TopicTag $tag, bool $active): TopicTag
    {
        $tag->update(['is_active' => $active]);

        return $tag;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, category: string, description: ?string}
     *
     * @throws ValidationException
     */
    private function validated(array $data, ?TopicTag $current): array
    {
        // The categories in use, and the one the tag has even if it was retired since (Task #116).
        $categories = array_keys($this->categories->options($current?->category));

        $clean = Validator::make([
            'name' => is_string($data['name'] ?? null) ? trim($data['name']) : ($data['name'] ?? null),
            'category' => $data['category'] ?? null,
            'description' => is_string($data['description'] ?? null) ? trim($data['description']) : null,
        ], [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX, Rule::unique('topic_tags', 'name')->ignore($current?->id)],
            'category' => ['required', 'string', Rule::in($categories)],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => __('categories.tags.give_a_name'),
            'name.unique' => __('categories.tags.name_taken'),
            'category.required' => __('categories.tags.choose_a_category'),
            'category.in' => __('categories.tags.choose_a_category'),
        ])->validate();

        return [
            'name' => $clean['name'],
            'category' => $clean['category'],
            'description' => ($clean['description'] ?? '') === '' ? null : $clean['description'],
        ];
    }
}
