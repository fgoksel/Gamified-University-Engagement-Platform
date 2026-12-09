<?php

namespace App\Enums;

/**
 * The controlled registry of actions a topic role can contain.
 *
 * A role definition is only ever a list of these values. A role's name never
 * confers anything, and nothing outside this list can be put in a role.
 * Creating topics, organising them, administering access and defining roles
 * are separate capabilities on purpose.
 */
enum Capability: string
{
    case View = 'topic.view';

    case Create = 'topic.create';

    case Edit = 'topic.edit';

    case Organise = 'topic.organise';

    case Archive = 'topic.archive';

    case AccessView = 'access.view';

    case AccessAssign = 'access.assign';

    case AccessEnd = 'access.end';

    // "Invite people" (Task #176, accounts and roles of 11 November): bring people into the area and the
    // areas below, one person or a whole file, with a role the inviter may pass on. Started as the
    // import of Task #72 (S3: passed on like the others), so the stored value stays access.import.
    case InvitePeople = 'access.import';

    case DefineRoles = 'role.define';

    case EventsView = 'events.view';

    case EventsApply = 'events.apply';

    // "Earn points" (Task #171, accounts and roles of 11 November): the holder earns points and
    // appears on leaderboards; it replaces the student account type. Whoever may pass on Apply to
    // events may pass this on too without holding it (TopicAccess::delegable), so an area admin
    // makes people students without becoming one.
    case EarnPoints = 'points.earn';

    case EventsCreate = 'events.create';

    case EventsManage = 'events.manage';

    case ApplicationsManage = 'applications.manage';

    case PointsCredit = 'points.credit';

    case QrCodesManage = 'qr_codes.manage';

    // Task #89: make the area leaderboards of this topic and the topics below it.
    case LeaderboardsManage = 'leaderboards.manage';

    // Task #116: add, rename, recolour and retire the categories of the whole tree. Shared by every
    // branch, so it only counts on an assignment on a top area (CategoryList::canManage()).
    case CategoriesManage = 'categories.manage';

    public function label(): string
    {
        return match ($this) {
            self::View => __('capabilities.view_areas'),
            self::Create => __('capabilities.add_areas'),
            self::Edit => __('capabilities.edit_any_area'),
            self::Organise => __('capabilities.move_areas'),
            self::Archive => __('capabilities.archive_areas'),
            self::AccessView => __('capabilities.see_who_has_access'),
            self::AccessAssign => __('capabilities.give_people_roles'),
            self::AccessEnd => __('capabilities.end_and_replace_roles'),
            self::InvitePeople => __('capabilities.invite_people'),
            self::DefineRoles => __('capabilities.define_roles'),
            self::EventsView => __('capabilities.view_events'),
            self::EventsApply => __('capabilities.apply_to_events'),
            self::EarnPoints => __('capabilities.earn_points'),
            self::EventsCreate => __('capabilities.create_draft_events'),
            self::EventsManage => __('capabilities.manage_events'),
            self::ApplicationsManage => __('capabilities.manage_applicants'),
            self::PointsCredit => __('capabilities.credit_points'),
            self::QrCodesManage => __('capabilities.manage_event_qr_codes'),
            self::LeaderboardsManage => __('capabilities.manage_leaderboards'),
            self::CategoriesManage => __('capabilities.manage_categories'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::View => __('capabilities.open_the_area_and_everything'),
            self::Create => __('capabilities.add_child_areas_and_edit'),
            self::Edit => __('capabilities.change_the_title_code'),
            self::Organise => __('capabilities.move_an_area_with_everything'),
            self::Archive => __('capabilities.hide_an_area_and_everything'),
            self::AccessView => __('capabilities.see_the_people_and_roles'),
            self::AccessAssign => __('capabilities.give_an_existing_role'),
            self::AccessEnd => __('capabilities.end_or_hand_over'),
            self::InvitePeople => __('capabilities.invite_people_help'),
            self::DefineRoles => __('capabilities.create_and_edit_reusable_roles'),
            self::EventsView => __('capabilities.browse_the_published_visible_events'),
            self::EventsApply => __('capabilities.apply_for_the_published_events'),
            self::EarnPoints => __('capabilities.earn_points_help'),
            self::EventsCreate => __('capabilities.create_events_and_edit_their'),
            self::EventsManage => __('capabilities.edit_publish_put_on_hold'),
            self::ApplicationsManage => __('capabilities.review_accept_waitlist_or_reject'),
            self::PointsCredit => __('capabilities.confirm_attendance_and_credit'),
            self::QrCodesManage => __('capabilities.create_configure_and_print'),
            self::LeaderboardsManage => __('capabilities.create_edit_and_delete_leaderboards'),
            self::CategoriesManage => __('capabilities.add_rename_and_retire_the_categories'),
        };
    }

    /**
     * Capabilities that only make sense together with others.
     *
     * @return list<self>
     */
    public function requires(): array
    {
        return match ($this) {
            self::View => [],
            self::AccessView => [self::View],
            self::AccessAssign, self::AccessEnd, self::InvitePeople => [self::View, self::AccessView],
            self::EventsApply, self::EventsCreate, self::EarnPoints => [self::View, self::EventsView],
            self::EventsManage => [self::View, self::EventsView, self::EventsCreate],
            self::ApplicationsManage, self::PointsCredit => [self::View, self::EventsView],
            self::QrCodesManage => [self::View, self::EventsView, self::PointsCredit],
            default => [self::View],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }

    /**
     * Registry shown by the role builder.
     *
     * @return list<array{value: string, label: string, description: string, requires: list<string>}>
     */
    public static function registry(): array
    {
        return array_map(fn (self $case) => [
            'value' => $case->value,
            'label' => $case->label(),
            'description' => $case->description(),
            'requires' => array_map(fn (self $required) => $required->value, $case->requires()),
        ], self::cases());
    }

    /**
     * Keep only registry values, without duplicates, in registry order.
     *
     * @param  iterable<mixed>  $values
     * @return list<string>
     */
    public static function normalise(iterable $values): array
    {
        $given = collect($values)->map(fn ($value) => (string) $value)->all();

        return array_values(array_filter(self::values(), fn (string $value) => in_array($value, $given, true)));
    }
}
