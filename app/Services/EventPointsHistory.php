<?php

namespace App\Services;

use App\Models\Event;
use App\Models\PointTransaction;

/**
 * The points of one event, oldest first: every award and every take-back, with who got it, how it was
 * given, who gave or took it and why (Task #178, Event moderation's "Points history").
 */
class EventPointsHistory
{
    /**
     * @return list<array{when: string, who: string, points: string, how: string, by: string, note: ?string, reversal: bool}>
     */
    public function rows(Event $event): array
    {
        return PointTransaction::query()
            ->where('event_id', $event->id)
            ->with(['student:id,name,neptun_code', 'creditedBy:id,name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PointTransaction $row): array => [
                'when' => $row->created_at->translatedFormat('j M Y, H:i'),
                'who' => __('admin.event_moderation.person_with_code', [
                    'name' => $row->student?->name ?? '—',
                    'neptun' => $row->student?->neptun_code ?? '—',
                ]),
                'points' => ($row->points > 0 ? '+' : '').$row->points,
                'how' => $row->type === PointTransaction::REVERSAL
                    ? __('admin.event_moderation.route_taken_back')
                    : $this->routeLabel((string) $row->source),
                'by' => $row->creditedBy?->name ?? '—',
                'note' => $row->reversal_reason,
                'reversal' => $row->type === PointTransaction::REVERSAL,
            ])
            ->all();
    }

    private function routeLabel(string $source): string
    {
        return match ($source) {
            PointLedger::PASSPORT => __('admin.event_moderation.route_passport'),
            PointLedger::QR_LIVE => __('admin.event_moderation.route_live_qr'),
            PointLedger::QR_SLIP => __('admin.event_moderation.route_slip'),
            PointLedger::QR_POSTER => __('admin.event_moderation.route_poster'),
            PointLedger::IMPORT => __('admin.event_moderation.route_import'),
            PointLedger::MILESTONE => __('admin.event_moderation.route_milestone'),
            default => __('admin.event_moderation.route_other'),
        };
    }
}
