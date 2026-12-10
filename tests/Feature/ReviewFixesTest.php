<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The review of 25 November (#125, #133): the behaviour is in the Vue components, so this checks
 * the markers that the fixes leave in them. Nothing here opens a browser.
 */
class ReviewFixesTest extends TestCase
{
    private function source(string $path): string
    {
        return File::get(base_path("resources/js/$path"));
    }

    public function test_turn_off_has_a_busy_state_and_is_sent_once(): void
    {
        $dialog = $this->source('Components/Topics/GeneralAreaDialog.vue');

        // Turning it off goes through the form (Task #145), so the buttons are disabled while it is on its way.
        $this->assertStringContainsString('form.transform(() => ({ role_definition_id: null })).put(', $dialog);
        $this->assertStringContainsString(':loading="turningOff"', $dialog);
        $this->assertStringContainsString(':disabled="form.processing"', $dialog);
    }

    public function test_the_role_picker_error_is_announced_and_linked_to_the_fieldset(): void
    {
        $picker = $this->source('Components/Topics/RolePicker.vue');

        $this->assertStringContainsString('role="alert"', $picker);
        $this->assertStringContainsString(':aria-describedby="error ? errorId : undefined"', $picker);
    }

    public function test_the_badge_card_uses_btn_and_the_icon_cards_have_a_hover_state(): void
    {
        $card = $this->source('Components/Events/EventBadgeCard.vue');

        $this->assertStringContainsString('<Btn', $card);
        $this->assertStringNotContainsString('<button', $card);
        $this->assertStringContainsString('hover:bg-surface-muted', $card);
        $this->assertStringContainsString('hover:bg-surface-muted', $this->source('Components/Topics/RolePicker.vue'));
    }

    public function test_badge_names_can_be_read_on_touch(): void
    {
        $this->assertStringContainsString(':aria-expanded=', $this->source('Components/Badges/BadgeIcons.vue'));
    }

    public function test_a_failed_save_moves_focus_to_the_first_error(): void
    {
        $app = $this->source('app.js');

        $this->assertStringContainsString('router.on("error"', $app);
        $this->assertStringContainsString('[aria-invalid="true"]', $app);
    }
}
